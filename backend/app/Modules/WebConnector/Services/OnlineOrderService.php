<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Plan;
use App\Modules\Catalog\Services\PriceResolver;
use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Events\OrderApproved;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Services\Services\ServiceLifecycle;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;

/**
 * Compra directa de la web ya PAGADA → pedido aprobado y servicios `pending` (RN-ORD-006/007).
 *
 * No despacha OrderApproved: ese evento haría que Billing emita una segunda factura. La factura del
 * checkout es la del pedido y sus líneas quedan enlazadas a los servicios creados. Idempotente por
 * factura. El precio de la línea es el REGULAR del plan (lo hereda la suscripción para renovar): el
 * cupón o la promoción solo rebajan el primer periodo, que ya está cobrado en la factura.
 */
final class OnlineOrderService
{
    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly PriceResolver $prices,
        private readonly ServiceLifecycle $lifecycle,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{order: Order, services: list<\App\Modules\Services\Models\Service>}|null null si el plan ya no existe */
    public function registerPaid(Invoice $invoice, Customer $customer): ?array
    {
        $custom = (array) $invoice->custom;
        $main = Plan::query()->with('product')->find($custom['plan_id'] ?? null);
        if ($main === null || $main->product === null) {
            return null;
        }
        $currency = trim((string) $invoice->currency);

        return DB::transaction(function () use ($invoice, $customer, $custom, $main, $currency): array {
            $key = 'self-service:'.$invoice->id;
            $existing = Order::query()->where('idempotency_key', $key)->first();
            if ($existing !== null) {
                return ['order' => $existing, 'services' => []];
            }
            $order = new Order;
            $order->forceFill([
                'number' => $this->nextNumber(), 'customer_id' => $customer->id, 'brand_id' => $invoice->brand_id, 'currency' => $currency,
                'total_minor' => (int) $invoice->total_minor, 'status' => 'approved', 'channel' => 'sales', 'idempotency_key' => $key,
                'approved_at' => now(), 'payment_validated_at' => now(), 'invoice_id' => $invoice->id,
                'notes' => 'Compra directa en la web. Comprobante '.($invoice->fullNumber() ?? $invoice->id).'.',
            ])->save();

            // Configuración elegida por línea (SO/ubicación/disco/RAM/CPU/extras del VPS), por plan_id.
            $lineConfigs = (array) ($custom['line_configs'] ?? []);
            $itemByProduct = [];
            foreach ($this->resolvePlans($main, $custom) as $index => $plan) {
                $base = ($index === 0 ? array_filter([
                    'domain' => ! empty($custom['domain']) ? (string) $custom['domain'] : null,
                    'os' => ! empty($custom['os']) ? (string) $custom['os'] : null,
                    'region' => ! empty($custom['region']) ? (string) $custom['region'] : null,
                ], static fn ($v): bool => $v !== null) : []) + ['cycle' => $plan->cycle];
                // La selección de la línea (si la hay) viaja al servicio y a la tarea de activación.
                $selection = (array) ($lineConfigs[(string) $plan->id] ?? []);
                if ($selection !== []) {
                    $base['selection'] = $selection;
                }
                $item = new OrderItem;
                $item->forceFill([
                    'order_id' => $order->id, 'product_id' => $plan->product_id, 'plan_id' => $plan->id,
                    'description' => "{$plan->product->name} · {$plan->name}", 'quantity' => '1',
                    'unit_price_minor' => (int) ($this->prices->current($plan->id, $currency)?->price_minor ?? 0), 'currency' => $currency,
                    // La primera línea lleva el dominio y, para un VPS, el SO y la región elegidos (los usa el aprovisionador).
                    'config' => $base,
                ])->save();
                $itemByProduct[(string) $plan->product_id] = (string) $item->id;
            }
            $this->audit->record('order.created', 'order', $order->id, null, $order->refresh()->attributesToArray(),
                ['origin' => 'self_service_checkout', 'invoice_id' => $invoice->id], $customer->id, ['type' => 'system', 'id' => null]);

            $services = $this->lifecycle->createFromOrder(new OrderApproved(
                (string) $order->organization_id, (string) $order->id, (string) $customer->id, (string) $order->brand_id, $currency,
                (int) $order->total_minor, array_values($itemByProduct), (bool) $main->product->requires_contract, null,
            ));

            // La factura ya cobrada queda enlazada al servicio de cada línea.
            foreach ($services as $service) {
                DB::table('invoice_items')->where('invoice_id', $invoice->id)->where('product_id', $service->product_id)
                    ->whereNull('service_id')->update(['service_id' => $service->id]);
            }
            if (config('hub.services.auto_activate', false)) {
                foreach ($services as $i => $service) {
                    try {
                        $services[$i] = $this->lifecycle->transition($service, 'activate', 'Activación automática de la compra en línea', null, 'order');
                    } catch (ProblemException) {
                        // Requiere contrato o el proveedor falló: queda pendiente y se crea la tarea.
                    }
                }
            }

            return ['order' => $order, 'services' => $services];
        });
    }

    /**
     * Planes a crear como servicios. Si la compra en línea trae los `plan_id` exactos de cada línea
     * (`custom.plan_lines`), se usan tal cual: así cada plan cobrado se entrega con SU plan y ciclo,
     * aunque un complemento tenga un ciclo distinto al principal. Para compras/facturas antiguas sin
     * `plan_lines`, se cae al mapeo por producto en el mismo ciclo del principal.
     *
     * @param  array<string, mixed>  $custom
     * @return list<Plan>
     */
    private function resolvePlans(Plan $main, array $custom): array
    {
        $ids = array_values(array_filter((array) ($custom['plan_lines'] ?? []), 'is_string'));
        if ($ids === []) {
            return $this->plans($main, (array) ($custom['addons'] ?? []));
        }

        $byId = Plan::query()->with('product')->whereIn('id', $ids)->get()->keyBy('id');
        $plans = [];
        $seen = [];
        foreach ($ids as $id) {
            $plan = $byId->get($id);
            if ($plan !== null && $plan->product !== null && ! isset($seen[$id])) {
                $plans[] = $plan;
                $seen[$id] = true;
            }
        }
        // El principal siempre va, y primero (robustez si su línea se perdiera de la lista).
        if (! isset($seen[(string) $main->id])) {
            array_unshift($plans, $main);
        }

        return $plans;
    }

    /**
     * Plan comprado y el plan de cada complemento en el mismo ciclo (compat para compras antiguas).
     *
     * @param  array<int, mixed>  $addonProducts
     * @return list<Plan>
     */
    private function plans(Plan $main, array $addonProducts): array
    {
        $plans = [$main];
        foreach (array_filter($addonProducts, 'is_string') as $productId) {
            $plan = Plan::query()->with('product')->where('product_id', $productId)->where('cycle', $main->cycle)->where('is_active', true)->orderBy('created_at')->first();
            if ($plan !== null && $plan->product !== null && $productId !== (string) $main->product_id) {
                $plans[] = $plan;
            }
        }

        return $plans;
    }

    private function nextNumber(): string
    {
        $org = $this->organization->id();
        DB::table('code_sequences')->insertOrIgnore(['organization_id' => $org, 'entity' => 'order', 'prefix' => 'PED', 'padding' => 6, 'next_value' => 1]);

        return (string) DB::selectOne('select hub_next_code(?, ?) as code', [$org, 'order'])->code;
    }
}
