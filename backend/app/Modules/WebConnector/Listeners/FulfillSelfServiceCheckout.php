<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Listeners;

use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\PortalAccessService;
use App\Models\User;
use App\Modules\Domains\Jobs\RegisterPurchasedDomain;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\WebConnector\Services\DomainPurchaseService;
use App\Modules\WebConnector\Services\OnlineOrderService;
use App\Modules\Tenancy\Support\TenantDomainHostResolver;
use App\Modules\Work\Services\TaskService;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Al pagarse una factura del checkout de autoservicio de la web (custom.self_service):
 *  1) da acceso al portal al comprador (contacto + usuario cliente → dispara su
 *     invitación por correo, que es el flujo ya existente), y
 *  2) registra el pedido ya pagado y crea el servicio `pending` enlazado a la factura
 *     (RN-ORD-006/007), sin emitir otra factura, y
 *  3) deja una tarea para que el personal ACTIVE el servicio, porque activarlo puede ser una
 *     compra real en el proveedor. Con `hub.services.auto_activate` se activa en el acto.
 * Idempotente: marca la factura (custom.self_service_fulfilled) para no repetir.
 */
final class FulfillSelfServiceCheckout implements ShouldQueue
{
    use InteractsWithQueue;

    public function __construct(
        private readonly PortalAccessService $portal,
        private readonly TaskService $tasks,
        private readonly CurrentOrganization $organization,
        private readonly NotificationService $notifications,
        private readonly OnlineOrderService $orders,
        private readonly DomainPurchaseService $domains,
        private readonly SettingsReader $settings,
    ) {}

    public function handle(InvoicePaid $event): void
    {
        $this->organization->set($event->organizationId);
        $invoice = Invoice::query()->find($event->invoiceId);
        if ($invoice === null) {
            return;
        }
        $custom = (array) $invoice->custom;
        if (empty($custom['self_service']) || ! empty($custom['self_service_fulfilled'])) {
            return;
        }
        $customer = Customer::query()->find($invoice->customer_id);
        if ($customer === null) {
            return;
        }
        $hasEmail = (string) $customer->email !== '';

        DB::transaction(function () use ($invoice, $custom, $customer, $hasEmail): void {
            // 1) Contacto primario con el correo del comprador (si no existe).
            $email = mb_strtolower((string) $customer->email);
            $contact = ! $hasEmail ? null : Contact::query()->where('customer_id', $customer->id)
                ->whereRaw('lower(email) = ?', [$email])->first();
            if ($contact === null && $hasEmail) {
                $contact = new Contact;
                $contact->forceFill([
                    'customer_id' => $customer->id, 'name' => (string) $customer->legal_name,
                    'email' => $email, 'is_primary' => true, 'locale' => $customer->locale ?? 'es',
                ])->save();
            }

            // 2) Acceso al portal (crea el usuario cliente → invitación por correo). Idempotente.
            if ($contact !== null && $contact->user_id === null && ! User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
                $this->portal->grant($contact, 'customer_admin');
            }

            // 3a) Dominio comprado en línea: pedido y registro en cola, tras confirmar la transacción.
            if (! empty($custom['domain_purchase'])) {
                $item = $this->domains->registerPaid($invoice, $customer)['item_id'];
                $invoice->forceFill(['custom' => $custom + ['self_service_fulfilled' => true]])->save();
                RegisterPurchasedDomain::dispatch((string) $invoice->organization_id, $item)->afterCommit();

                return;
            }

            // 3) Pedido pagado + servicio(s) pendientes enlazados a esta factura.
            $registered = $this->orders->registerPaid($invoice, $customer);
            $pending = array_values(array_filter($registered['services'] ?? [], static fn ($s): bool => $s->status === 'pending'));

            // 4) Tarea para el personal: activar lo que quedó pendiente (o registrarlo a mano si el plan ya no existe).
            $domain = ! empty($custom['domain']) ? ' · dominio '.$custom['domain'] : '';
            $number = $invoice->fullNumber() ? ' ('.$invoice->fullNumber().')' : '';
            if ($registered === null || $pending !== []) {
                // Tarea delegada al rol responsable (ajuste); sin usuarios de ese rol queda sin asignar.
                $roleCode = (string) ($this->settings->get('web_connector.self_service.fulfillment_role', 'support') ?: 'support');
                $assigneeId = DB::table('users as u')
                    ->join('user_roles as ur', 'ur.user_id', '=', 'u.id')
                    ->join('roles as r', 'r.id', '=', 'ur.role_id')
                    ->where('ur.organization_id', $customer->organization_id)
                    ->where('r.code', $roleCode)
                    ->whereNull('u.deleted_at')
                    ->where('u.status', 'active')
                    ->where(fn ($q) => $q->whereNull('ur.expires_at')->orWhere('ur.expires_at', '>', now()))
                    ->orderBy('u.created_at')
                    ->value('u.id');
                $this->tasks->create([
                    'title' => 'Activar servicio comprado en línea'.$number,
                    'description' => 'Compra directa pagada por '.$customer->legal_name.$domain.'. '.($registered === null
                        ? 'El plan comprado ya no existe en el catálogo: registre el pedido y el servicio a mano.'
                        : 'Pedido '.$registered['order']->number.'. Active: '.implode(', ', array_map(static fn ($s): string => $s->code.' · '.$s->label, $pending)).'.'),
                    'priority' => 'high', 'customer_id' => $customer->id,
                    'service_id' => $pending !== [] ? $pending[0]->id : null,
                    'assignee_id' => $assigneeId !== null ? (string) $assigneeId : null,
                    'custom' => ['fulfillment_role' => $roleCode, 'source' => 'self_service_checkout'],
                ]);
            }

            // 5) Marca la factura como cumplida (idempotencia).
            $invoice->forceFill(['custom' => $custom + ['self_service_fulfilled' => true]])->save();
        });

        // 6) Correo de confirmación de compra (independiente de la invitación al portal).
        //    Best-effort: un fallo de notificación no debe deshacer el cumplimiento ya confirmado.
        if ($hasEmail) {
            $this->sendPurchaseConfirmation($invoice, $customer);
        }
    }

    /** Envía al comprador el detalle de lo que compró y el total. Idempotente (dedupe por factura). */
    private function sendPurchaseConfirmation(Invoice $invoice, Customer $customer): void
    {
        $currency = (string) ($invoice->currency ?? 'PEN');
        $money = static function (int $minor) use ($currency): string {
            return ($currency === 'PEN' ? 'S/ ' : trim($currency).' ').number_format($minor / 100, 2);
        };
        $detalle = $invoice->items()->get()
            ->map(static function ($item) use ($money): string {
                $description = trim((string) $item->description);
                return ($description === '' ? 'Servicio' : $description).' — '.$money((int) $item->total_minor);
            })
            ->implode(' · ');
        if ($detalle === '') {
            $detalle = 'Compra en línea';
        }

        // URL del portal del cliente: dominio propio del inquilino (W6) si está activo,
        // o el host global de plataforma como respaldo (igual criterio que los enlaces del portal).
        $host = $customer->organization_id !== null
            ? TenantDomainHostResolver::activePortalHostForOrganization((string) $customer->organization_id)
            : null;
        $portalUrl = $host !== null ? 'https://'.$host : rtrim((string) config('hub.portal.url'), '/');

        try {
            $this->notifications->send([
                'template_code' => 'checkout.purchase_confirmation',
                'event' => 'checkout.purchase_confirmation',
                'recipient_address' => (string) $customer->email,
                'customer_id' => $customer->id,
                'brand_id' => $invoice->brand_id,
                'locale' => $customer->locale ?? 'es',
                'entity_type' => 'invoice',
                'entity_id' => $invoice->id,
                'variables' => [
                    'cliente' => (string) $customer->legal_name,
                    'numero' => $invoice->fullNumber() ?? '',
                    'fecha' => optional($invoice->issue_date)->format('d/m/Y') ?? now()->format('d/m/Y'),
                    'detalle' => $detalle,
                    'total' => $money((int) $invoice->total_minor),
                    'portal_url' => $portalUrl,
                ],
            ]);
        } catch (\Throwable $exception) {
            Log::warning('No se pudo enviar la confirmación de compra', [
                'invoice_id' => $invoice->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
