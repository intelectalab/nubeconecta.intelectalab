<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\CardPaymentService;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Customers\Models\Customer;
use App\Modules\Domains\Contracts\DomainLookup;
use App\Modules\Domains\Services\DomainRegistrationService;
use App\Modules\Domains\Services\DomainTransferService;
use App\Modules\Domains\Services\Whois\DomainName;
use App\Modules\Orders\Events\OrderApproved;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Services\OrderTotals;
use App\Modules\Services\Services\ServiceLifecycle;
use App\Modules\Vault\Services\VaultService;
use App\Modules\WebConnector\Models\WpSite;
use App\Modules\WebConnector\Services\Domains\DomainPriceCatalog;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Compra en línea de un dominio (RN-ORD-017): precio y disponibilidad los pone el servidor, se cobra
 * con la pasarela del checkout y, pagada la factura, se crea el pedido y se encola el registro.
 */
final class DomainPurchaseService
{
    private const ORIGIN = 'domain_checkout';

    public function __construct(
        private readonly DomainLookup $registry,
        private readonly DomainPriceCatalog $prices,
        private readonly DomainRegistrationService $registrations,
        private readonly CheckoutService $checkout,
        private readonly InvoiceService $invoices,
        private readonly CardPaymentService $cards,
        private readonly ServiceLifecycle $lifecycle,
        private readonly AuditLogger $audit,
        private readonly CurrentOrganization $organization,
        private readonly SettingsReader $settings,
        private readonly DomainTransferService $transfers,
        private readonly VaultService $vault,
    ) {}

    public function enabled(): bool
    {
        return $this->settings->bool('orders.online.enabled', true) && $this->settings->bool('orders.online.domain_purchase_enabled', false) && $this->cards->enabled();
    }

    /**
     * Lo que verá el comprador antes de pagar: disponibilidad y total con IGV. No crea nada.
     *
     * @return array<string, mixed>
     */
    public function quote(WpSite $site, string $input, string $currency): array
    {
        [$domain, , $price] = $this->resolve($site, $input, $currency);
        $rate = $this->checkout->taxRatePercent((string) $site->organization_id) ?? '0';
        $status = $this->status($domain, $price['tld']);

        return [
            'domain' => $domain, 'status' => $status, 'purchasable' => $status === 'available' && $this->enabled(), 'years' => 1, 'currency' => $currency,
            'subtotal_minor' => $price['register_minor'], 'tax_minor' => OrderTotals::tax($price['register_minor'], $rate), 'tax_rate_percent' => $rate,
            'amount_minor' => $price['register_minor'] + OrderTotals::tax($price['register_minor'], $rate),
            'renew_amount_minor' => $price['renew_minor'] === null ? null : $price['renew_minor'] + OrderTotals::tax($price['renew_minor'], $rate),
        ];
    }

    /**
     * @param  array<string, mixed>  $in
     * @return array{redirect_url: ?string, invoice_number: ?string, amount_minor: int, currency: string}
     */
    public function purchase(WpSite $site, array $in, ?Customer $customer = null): array
    {
        if (! $this->enabled()) {
            throw new ProblemException(409, 'domain_purchase_disabled', 'La compra de dominios en línea no está disponible por ahora. Escríbanos para adquirirlo.');
        }
        $currency = (string) ($in['currency'] ?? 'PEN');
        [$domain, $tld, $price] = $this->resolve($site, (string) $in['domain'], $currency);
        if ($price['renew_minor'] === null) {
            throw new ProblemException(409, 'renewal_price_missing', 'Esta extensión aún no se vende en línea. Escríbanos para adquirirla.');
        }
        $status = $this->status($domain, $tld, true);
        if ($status !== 'available') {
            throw ProblemException::validation(['domain' => [match ($status) {
                'unknown' => 'No pudimos confirmar que el dominio esté libre. Inténtelo en unos minutos.',
                'premium' => 'Este dominio tiene un precio especial. Escríbanos para cotizarlo.',
                default => 'Este dominio ya no está disponible. Elija otro.',
            }]]);
        }

        $buyer = $customer;
        $customer ??= $this->checkout->findOrCreateCustomer($in, $currency, (string) $site->brand_id);
        $registrant = [
            'name' => $in['holder_name'] ?? $in['name'], 'company' => $in['doc_type'] === 'ruc' ? $in['name'] : null,
            'tax_id_type' => $in['doc_type'], 'tax_id' => $in['doc_number'], 'email' => mb_strtolower((string) $in['email']), 'phone' => self::phone((string) $in['phone']),
            'address' => ['line1' => $in['address'], 'city' => $in['city'], 'state' => $in['state'], 'postal_code' => $in['postal_code'], 'country' => strtoupper((string) $in['country'])],
        ];
        $hash = hash('sha256', (string) json_encode(['domain' => $domain, 'currency' => $currency, 'price' => $price['register_minor'], 'registrant' => $registrant]));
        $invoice = DB::transaction(function () use ($customer, $site, $currency, $domain, $tld, $price, $registrant, $hash): Invoice {
            DB::table('customers')->where('id', $customer->id)->lockForUpdate()->first(); // dos clics, una factura
            // Un reenvío del mismo formulario reusa la factura impaga en lugar de emitir otra.
            $open = Invoice::query()->where('customer_id', $customer->id)->whereIn('status', ['draft', 'issued', 'partially_paid', 'overdue'])
                ->whereRaw("custom->>'origin' = ?", [self::ORIGIN])->whereRaw("custom->>'cart_hash' = ?", [$hash])->where('created_at', '>=', now()->subHours(24))->latest()->first();
            if ($open !== null) {
                return $open;
            }
            $today = CarbonImmutable::today();

            return $this->invoices->draftForCheckout((string) $customer->id, (string) $site->brand_id, $currency, [[
                'kind' => 'service', 'service_id' => null, 'subscription_id' => null, 'product_id' => $this->productId(), 'description' => 'Registro del dominio '.$domain.' · 1 año',
                'period_start' => $today->toDateString(), 'period_end' => $today->addYearNoOverflow()->subDay()->toDateString(),
                'quantity' => '1', 'unit_price_minor' => $price['register_minor'], 'amount_minor' => $price['register_minor'], 'taxed' => true,
            ]], [
                'origin' => self::ORIGIN, 'self_service' => true, 'wp_site_id' => $site->id, 'cart_hash' => $hash,
                'domain_purchase' => ['domain' => $domain, 'tld' => $tld, 'paid_minor' => $price['register_minor'], 'renew_minor' => $price['renew_minor'], 'registrant' => $registrant],
            ]);
        });
        $session = $this->cards->start($invoice, (string) $customer->id, (string) ($in['idempotency_key'] ?? Str::uuid()), $in['payer_email'] ?? $customer->email, $buyer === null ? $this->checkout->thanksUrl($site) : null);

        return ['redirect_url' => isset($session['redirect_url']) ? (string) $session['redirect_url'] : null, 'invoice_number' => $invoice->fullNumber(), 'amount_minor' => (int) $invoice->total_minor, 'currency' => $currency];
    }

    /**
     * ¿Se puede traer ese dominio y cuánto cuesta? No crea nada (RN-DOM-023).
     *
     * @return array<string, mixed>
     */
    public function transferQuote(WpSite $site, string $input, string $currency): array
    {
        [$domain, $tld, $price] = $this->resolve($site, $input, $currency);
        $rate = $this->checkout->taxRatePercent((string) $site->organization_id) ?? '0';
        $problem = $this->transferProblem($domain, $tld, $price);
        $net = $price['transfer_minor'];

        return [
            'domain' => $domain, 'transferable' => $problem === null && $this->transferEnabled(), 'problem' => $problem ?? ($this->transferEnabled() ? null : 'El traslado en línea no está disponible. Escríbanos y lo gestionamos.'), 'currency' => $currency,
            'subtotal_minor' => $net, 'tax_minor' => $net === null ? null : OrderTotals::tax($net, $rate), 'amount_minor' => $net === null ? null : $net + OrderTotals::tax($net, $rate),
            'renew_amount_minor' => $price['renew_minor'] === null ? null : $price['renew_minor'] + OrderTotals::tax($price['renew_minor'], $rate),
        ];
    }

    /** @return array{redirect_url: ?string, amount_minor: int, currency: string} */
    public function transfer(WpSite $site, Customer $customer, string $input, string $authCode, string $currency, string $idempotencyKey, ?string $payerEmail): array
    {
        if (! $this->transferEnabled()) {
            throw new ProblemException(409, 'domain_transfer_disabled', 'El traslado en línea no está disponible. Escríbanos y lo gestionamos.');
        }
        [$domain, $tld, $price] = $this->resolve($site, $input, $currency);
        if (($problem = $this->transferProblem($domain, $tld, $price)) !== null) {
            throw ProblemException::validation(['domain' => [$problem]]);
        }
        $hash = hash('sha256', (string) json_encode(['transfer' => $domain, 'currency' => $currency, 'price' => $price['transfer_minor']]));
        $invoice = DB::transaction(function () use ($site, $customer, $domain, $tld, $price, $currency, $hash, $authCode): Invoice {
            DB::table('customers')->where('id', $customer->id)->lockForUpdate()->first();
            $open = Invoice::query()->where('customer_id', $customer->id)->where('status', 'draft')->whereRaw("custom->>'origin' = ? and custom->>'cart_hash' = ?", [self::ORIGIN, $hash])->where('created_at', '>=', now()->subHours(24))->latest()->first();
            $secret = $open === null ? null : $this->vault->systemSecret((string) ($open->custom['domain_purchase']['secret_id'] ?? ''));
            if ($open !== null && $secret !== null) {
                $this->vault->updateValue($secret, $authCode); // reenvió el formulario: vale el último código

                return $open;
            }
            $today = CarbonImmutable::today();

            return $this->invoices->draftForCheckout((string) $customer->id, (string) $site->brand_id, $currency, [[
                'kind' => 'service', 'service_id' => null, 'subscription_id' => null, 'product_id' => $this->productId(), 'description' => 'Traslado del dominio '.$domain.' · incluye 1 año',
                'period_start' => $today->toDateString(), 'period_end' => $today->addYearNoOverflow()->subDay()->toDateString(),
                'quantity' => '1', 'unit_price_minor' => $price['transfer_minor'], 'amount_minor' => $price['transfer_minor'], 'taxed' => true,
            ]], [
                'origin' => self::ORIGIN, 'self_service' => true, 'wp_site_id' => $site->id, 'cart_hash' => $hash,
                // El código va a la bóveda: aquí solo queda su referencia.
                'domain_purchase' => ['kind' => DomainTransferService::OPERATION, 'domain' => $domain, 'tld' => $tld, 'paid_minor' => $price['transfer_minor'], 'renew_minor' => $price['renew_minor'], 'secret_id' => $this->transfers->storeCode((string) $customer->id, $domain, $authCode)],
            ]);
        });
        $session = $this->cards->start($invoice, (string) $customer->id, $idempotencyKey, $payerEmail);

        return ['redirect_url' => (string) $session['redirect_url'], 'amount_minor' => (int) $invoice->total_minor, 'currency' => $currency];
    }

    public function transferEnabled(): bool
    {
        return $this->settings->bool('orders.online.enabled', true) && $this->settings->bool('portal.actions.domain_transfer.enabled', false) && $this->cards->enabled();
    }

    /** Motivo por el que no se puede trasladar, para el cliente; null si se puede. @param array<string, mixed> $price */
    private function transferProblem(string $domain, string $tld, array $price): ?string
    {
        if ($price['transfer_minor'] === null || $price['transfer_minor'] < 1 || $price['renew_minor'] === null) {
            return 'La extensión .'.$tld.' no se puede trasladar en línea. Escríbanos y lo vemos.';
        }
        if ($this->alreadyOurs($domain)) {
            return 'Ese dominio ya está con nosotros o su traslado está en curso.';
        }
        $lookup = $this->registry->lookup(Str::before($domain, '.'), $tld);
        if ($lookup['status'] === 'available') {
            return 'Ese dominio no está registrado. Puede registrarlo como nuevo.';
        }
        if ($lookup['status'] !== 'registered') {
            return 'No pudimos comprobar ese dominio. Inténtelo en unos minutos.';
        }
        $locks = array_map(static fn (string $s): string => strtolower((string) preg_replace('/[^a-z]/i', '', $s)), $lookup['whois']['status'] ?? []);
        if (array_filter($locks, static fn (string $s): bool => str_contains($s, 'transferprohibited')) !== []) {
            return 'El dominio está bloqueado. Desbloquéelo en la empresa donde lo tiene ahora y vuelva a intentarlo.';
        }
        $created = $lookup['whois']['created_at'] ?? null;
        $days = max(0, $this->settings->int('domains.transfer_out.min_days_since_registration_or_transfer', 60));

        return $created !== null && CarbonImmutable::parse($created)->gt(now()->subDays($days)) ? 'Un dominio nuevo no se puede trasladar hasta '.$days.' días después de su registro.' : null;
    }

    /**
     * Factura pagada → pedido aprobado, servicio `pending` y línea lista para registrar. Idempotente por factura.
     *
     * @return array{order: Order, item_id: string}
     */
    public function registerPaid(Invoice $invoice, Customer $customer): array
    {
        $buy = (array) $invoice->custom['domain_purchase'];
        $currency = trim((string) $invoice->currency);

        return DB::transaction(function () use ($invoice, $customer, $buy, $currency): array {
            $key = 'domain-checkout:'.$invoice->id;
            $existing = Order::query()->where('idempotency_key', $key)->first();
            if ($existing !== null) {
                return ['order' => $existing, 'item_id' => (string) DB::table('order_items')->where('order_id', $existing->id)->value('id')];
            }
            $org = $this->organization->id();
            DB::table('code_sequences')->insertOrIgnore(['organization_id' => $org, 'entity' => 'order', 'prefix' => 'PED', 'padding' => 6, 'next_value' => 1]);
            $order = new Order;
            $order->forceFill([
                'number' => (string) DB::selectOne('select hub_next_code(?, ?) as code', [$org, 'order'])->code, 'customer_id' => $customer->id, 'brand_id' => $invoice->brand_id,
                'currency' => $currency, 'total_minor' => (int) $invoice->total_minor, 'status' => 'approved', 'channel' => 'sales', 'idempotency_key' => $key,
                'approved_at' => now(), 'payment_validated_at' => now(), 'invoice_id' => $invoice->id, 'notes' => ($buy['kind'] ?? '') === DomainTransferService::OPERATION ? 'Traslado de dominio pedido por el cliente. Comprobante '.($invoice->fullNumber() ?? $invoice->id).'.' : 'Dominio comprado en línea. Comprobante '.($invoice->fullNumber() ?? $invoice->id).'.',
            ])->save();
            $item = new OrderItem;
            $item->forceFill([
                'order_id' => $order->id, 'product_id' => $this->productId(), 'plan_id' => null, 'description' => 'Dominio '.$buy['domain'], 'quantity' => '1',
                'unit_price_minor' => (int) $buy['paid_minor'], 'currency' => $currency,
                'config' => ['cycle' => 'annual'] + $buy + ['kind' => DomainRegistrationService::OPERATION],
            ])->save();
            $this->audit->record('order.created', 'order', $order->id, null, $order->refresh()->attributesToArray(), ['origin' => self::ORIGIN, 'invoice_id' => $invoice->id], $customer->id, ['type' => 'system', 'id' => null]);
            // Sin despachar OrderApproved: Billing emitiría una segunda factura.
            $services = $this->lifecycle->createFromOrder(new OrderApproved((string) $order->organization_id, (string) $order->id, (string) $customer->id, (string) $order->brand_id, $currency, (int) $order->total_minor, [(string) $item->id], false, null));
            foreach ($services as $service) {
                // La suscripción nacerá con el precio de RENOVACIÓN, no con el del registro.
                $custom = (array) $service->custom;
                $custom['order']['unit_price_minor'] = (int) $buy['renew_minor'];
                $service->forceFill(['custom' => $custom])->save();
                DB::table('invoice_items')->where('invoice_id', $invoice->id)->whereNull('service_id')->update(['service_id' => $service->id]);
            }

            return ['order' => $order, 'item_id' => (string) $item->id];
        });
    }

    /** @return array{0: string, 1: string, 2: array<string, mixed>} dominio, extensión y precio vigente */
    private function resolve(WpSite $site, string $input, string $currency): array
    {
        [$label, $tld] = DomainName::split($input);
        $price = $tld === null ? null : ($this->prices->prices((string) $site->organization_id, $currency, [$tld])[0] ?? null);
        if ($price === null || $price['register_minor'] < 1) {
            throw ProblemException::validation(['domain' => [$tld === null ? 'Escriba el dominio con su extensión, por ejemplo miempresa.com.' : 'No vendemos la extensión .'.$tld.' en línea.']]);
        }

        return [$label.'.'.$tld, (string) $tld, $price];
    }

    /** @return 'available'|'registered'|'reserved'|'premium'|'unknown' */
    private function status(string $domain, string $tld, bool $strict = false): string
    {
        if ($this->alreadyOurs($domain)) {
            return 'registered';
        }
        $status = $this->registry->lookup(Str::before($domain, '.'), $tld)['status'];
        if ($status !== 'available' || ! $strict) {
            return $status;
        }

        return match ($this->registrations->precheck($tld, $domain)) {
            'taken' => 'registered', 'premium' => 'premium', default => 'available',
        };
    }

    /** Ya es de un cliente nuestro, o ya se pagó y está por registrarse o trasladarse. */
    private function alreadyOurs(string $domain): bool
    {
        return DB::table('domains')->where('organization_id', $this->organization->id())->where('name', $domain)->whereNull('deleted_at')->whereNotIn('status', ['transferred_out', 'not_found'])->exists()
            || DB::table('order_items')->join('services', 'services.id', '=', 'order_items.service_id')->where('order_items.organization_id', $this->organization->id())
                ->whereRaw("order_items.config->>'kind' in (?, ?) and order_items.config->>'domain' = ?", [DomainRegistrationService::OPERATION, DomainTransferService::OPERATION, $domain])->whereIn('services.status', ['pending', 'active'])->exists();
    }

    /** Producto interno «Registro de dominio» de la organización; se crea la primera vez. */
    private function productId(): string
    {
        $org = $this->organization->id();
        $find = fn (): ?string => DB::table('products')->where('organization_id', $org)->where('code', 'DOMAIN-REGISTRATION')->value('id');
        if (($id = $find()) !== null) {
            return $id;
        }
        $category = DB::table('product_categories')->where('organization_id', $org)->where('kind', 'domain')->orderBy('created_at')->value('id');
        if ($category === null) {
            DB::table('product_categories')->insertOrIgnore(['id' => $category = (string) Str::uuid7(), 'organization_id' => $org, 'code' => 'dominios', 'name' => 'Dominios', 'kind' => 'domain']);
            $category = DB::table('product_categories')->where('organization_id', $org)->where('code', 'dominios')->value('id');
        }
        // No se ofrece como plan: la web de dominios es la única que lo vende.
        if (DB::table('products')->insertOrIgnore(['id' => $new = (string) Str::uuid7(), 'organization_id' => $org, 'code' => 'DOMAIN-REGISTRATION', 'category_id' => $category, 'name' => 'Registro de dominio', 'billing_type' => 'recurring', 'provisioning_rule' => 'manual', 'sellable_online' => false]) > 0) {
            $this->audit->record('product.created', 'product', $new, null, ['code' => 'DOMAIN-REGISTRATION'], ['origin' => self::ORIGIN], null, ['type' => 'system', 'id' => null]);
        }

        return (string) $find();
    }

    /** +51.999888777, el formato que piden los registradores. */
    private static function phone(string $phone): string
    {
        preg_match('/^\+(\d{1,3})[ .-]?(.+)$/', trim($phone), $m);

        return '+'.$m[1].'.'.preg_replace('/\D/', '', $m[2]);
    }
}
