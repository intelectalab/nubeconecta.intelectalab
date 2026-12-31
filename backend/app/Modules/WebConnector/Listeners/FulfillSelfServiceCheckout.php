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
use Illuminate\Support\Str;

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
            //    Lista TODOS los dominios comprados (nombre · registro/traslado · años) para que el personal los
            //    registre/traslade, no solo el primero; la compra en el registrador es una operación real.
            $domain = $this->domainSummary($custom);
            $number = $invoice->fullNumber() ? ' ('.$invoice->fullNumber().')' : '';
            $roleCode = (string) ($this->settings->get('web_connector.self_service.fulfillment_role', 'support') ?: 'support');
            $assigneeId = $this->fulfillmentAssignee((string) $customer->organization_id, $roleCode);

            if ($registered === null || $pending !== []) {
                // Tarea delegada al rol responsable (ajuste); sin usuarios de ese rol queda sin asignar.
                $this->tasks->create([
                    'title' => 'Activar servicio comprado en línea'.$number,
                    'description' => 'Compra directa pagada por '.$customer->legal_name.$domain.'. '.($registered === null
                        ? 'El plan comprado ya no existe en el catálogo: registre el pedido y el servicio a mano.'
                        : 'Pedido '.$registered['order']->number.'. Active: '.implode(', ', array_map(fn ($s): string => $s->code.' · '.$s->label.$this->selectionSummary($s), $pending)).'.'),
                    'priority' => 'high', 'customer_id' => $customer->id,
                    'service_id' => $pending !== [] ? $pending[0]->id : null,
                    'assignee_id' => $assigneeId !== null ? (string) $assigneeId : null,
                    'custom' => ['fulfillment_role' => $roleCode, 'source' => 'self_service_checkout'],
                ]);
            }

            // 4c) Dominios comprados en el carrito (registro/traslado): tarea propia SIEMPRE que haya alguno,
            //     aunque los servicios se activen solos (si no, nadie los registraría). Registrar/trasladar
            //     en el registrador es una compra real; el personal la ejecuta (alternativa manual, regla #11).
            $domainsToRegister = $this->registrableDomains($custom);
            if ($domainsToRegister !== []) {
                $this->tasks->create([
                    'title' => 'Registrar dominio(s) comprado(s) en línea'.$number,
                    'description' => 'Compra directa pagada por '.$customer->legal_name.'. Registre/traslade en el registrador: '
                        .implode('; ', $domainsToRegister).'.',
                    'priority' => 'high', 'customer_id' => $customer->id,
                    'assignee_id' => $assigneeId !== null ? (string) $assigneeId : null,
                    'custom' => ['fulfillment_role' => $roleCode, 'source' => 'self_service_checkout_domain'],
                ]);
            }

            // 4b) Cierra la compra del carrito (Tramo 3b) si la factura vino de una checkout_session:
            //     pedido, pago y fechas, en el mismo commit que crea el pedido (sin carrera entre listeners).
            if (! empty($custom['checkout_session_id'])) {
                $this->closeCheckoutSession((string) $custom['checkout_session_id'], $invoice, $registered['order'] ?? null);
                // Respaldo legal del comprador INVITADO: en el checkout sin usuario no se pudo
                // registrar la aceptación (legal_acceptances.user_id es obligatorio). Ahora que el
                // usuario existe, se asienta contra las versiones vigentes que aceptó al confirmar.
                if ($hasEmail) {
                    $this->recordCheckoutLegalAcceptance((string) $custom['checkout_session_id'], $customer, $email);
                }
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

    /** Usuario del rol responsable del cumplimiento en la organización (o null si no hay). */
    private function fulfillmentAssignee(string $organizationId, string $roleCode): ?string
    {
        $id = DB::table('users as u')
            ->join('user_roles as ur', 'ur.user_id', '=', 'u.id')
            ->join('roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.organization_id', $organizationId)
            ->where('r.code', $roleCode)
            ->whereNull('u.deleted_at')
            ->where('u.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.expires_at')->orWhere('ur.expires_at', '>', now()))
            ->orderBy('u.created_at')
            ->value('u.id');

        return $id !== null ? (string) $id : null;
    }

    /**
     * Dominios comprados que exigen registro/traslado en el registrador, como frases legibles para la
     * tarea del personal. Usa la lista completa `custom.domains`; si no está (compras antiguas), nada.
     *
     * @param  array<string, mixed>  $custom
     * @return list<string>
     */
    private function registrableDomains(array $custom): array
    {
        $out = [];
        foreach ((array) ($custom['domains'] ?? []) as $d) {
            $name = is_array($d) ? trim((string) ($d['name'] ?? '')) : '';
            $action = is_array($d) ? (string) ($d['action'] ?? '') : '';
            if ($name === '' || ! in_array($action, ['register', 'transfer'], true)) {
                continue;
            }
            $years = max(1, (int) ($d['years'] ?? 1));
            $out[] = $action === 'transfer'
                ? $name.' (traslado)'
                : $name.' (registro, '.$years.' año'.($years === 1 ? '' : 's').')';
        }

        return $out;
    }

    /**
     * Resumen de dominios para la tarea de activación del servicio. Prefiere la lista completa;
     * cae al nombre único (`custom.domain`) de compras antiguas.
     *
     * @param  array<string, mixed>  $custom
     */
    private function domainSummary(array $custom): string
    {
        $domains = $this->registrableDomains($custom);
        if ($domains !== []) {
            return ' · dominios: '.implode(', ', $domains);
        }

        return ! empty($custom['domain']) ? ' · dominio '.$custom['domain'] : '';
    }

    /**
     * Resumen legible de la configuración que el comprador eligió en la línea (VPS: SO, ubicación,
     * disco, RAM/CPU y extras), tomada de `service.custom.selection`, para que el personal sepa qué
     * aprovisionar sin abrir el pedido. Cadena vacía si la línea no trae selección.
     */
    private function selectionSummary(mixed $service): string
    {
        $sel = (array) (data_get($service->custom, 'selection') ?? []);
        if ($sel === []) {
            return '';
        }
        $parts = [];
        if (! empty($sel['os'])) {
            $parts[] = 'SO '.$sel['os'];
        }
        if (! empty($sel['location'])) {
            $parts[] = (string) $sel['location'];
        }
        if (! empty($sel['disk_type'])) {
            $parts[] = mb_strtoupper((string) $sel['disk_type']);
        }
        if (! empty($sel['ram_upgrade'])) {
            $parts[] = '+'.$sel['ram_upgrade'].' GB RAM';
        }
        if (! empty($sel['cpu_upgrade'])) {
            $parts[] = '+'.$sel['cpu_upgrade'].' vCPU';
        }
        if (! empty($sel['extras'])) {
            $labels = ['backups' => 'Backups', 'ipv4' => 'IPv4 extra', 'storage' => 'Almacenamiento extra'];
            $extras = array_values(array_filter(array_map('trim', explode(',', (string) $sel['extras']))));
            $extras = array_map(static fn (string $c): string => $labels[$c] ?? $c, $extras);
            if ($extras !== []) {
                $parts[] = implode(' + ', $extras);
            }
        }

        return $parts === [] ? '' : ' ['.implode(' · ', $parts).']';
    }

    /**
     * Sella la checkout_session (M-ORD, Tramo 3b): `completed` con el pedido si se creó, o `paid`
     * si el plan ya no existía (quedó la tarea manual). El pago se toma de la asignación del
     * comprobante. El CHECK del esquema exige pago y fecha para `paid`/`completed`, y pedido para
     * `completed`; si falta el pago (no debería), no se avanza y queda para revisión.
     */
    private function closeCheckoutSession(string $sessionId, Invoice $invoice, mixed $order): void
    {
        $paymentId = DB::table('payment_allocations')->where('invoice_id', $invoice->id)->value('payment_id');
        if ($paymentId === null) {
            Log::warning('Compra en línea pagada sin asignación de pago; sesión sin cerrar', ['invoice_id' => $invoice->id, 'checkout_session_id' => $sessionId]);

            return;
        }
        $orderId = $order?->id !== null ? (string) $order->id : null;
        $completed = $orderId !== null;
        DB::table('checkout_sessions')
            ->where('id', $sessionId)
            ->whereIn('status', ['open', 'manual_review', 'awaiting_payment', 'awaiting_validation', 'paid'])
            ->update([
                'status' => $completed ? 'completed' : 'paid',
                'order_id' => $orderId,
                'payment_id' => (string) $paymentId,
                'paid_at' => now(),
                'completed_at' => $completed ? now() : null,
                'updated_at' => now(),
            ]);

        // Cierra el carrito de origen: `converted` lo saca de findByToken (solo abiertos), así ese
        // carrito ya no puede generar otra compra ni otro cobro (evita el doble pago del mismo carrito).
        // El CHECK del esquema exige converted_at y customer_id al marcar `converted`.
        $sessionRow = DB::table('checkout_sessions')->where('id', $sessionId)->first(['cart_id', 'customer_id']);
        if ($sessionRow !== null && $sessionRow->cart_id !== null) {
            DB::table('carts')->where('id', $sessionRow->cart_id)->where('status', 'open')
                ->update(['status' => 'converted', 'converted_at' => now(), 'customer_id' => $sessionRow->customer_id, 'updated_at' => now()]);
        }
    }

    /**
     * Asienta la aceptación legal del comprador invitado tras el pago (M-ORD, Tramo E). El checkout
     * sin usuario no pudo escribir en `legal_acceptances` (user_id obligatorio); aquí se registra
     * contra las versiones PUBLICADAS de la marca (términos y privacidad) que el comprador aceptó al
     * confirmar (`terms_accepted_at`). Idempotente por `checkout_session_id`; para el checkout con
     * sesión iniciada la aceptación ya quedó en la confirmación, así que no se duplica.
     */
    private function recordCheckoutLegalAcceptance(string $sessionId, Customer $customer, string $email): void
    {
        $userId = User::query()->whereRaw('lower(email) = ?', [$email])->value('id');
        if ($userId === null) {
            return;
        }
        if (DB::table('legal_acceptances')->where('checkout_session_id', $sessionId)->exists()) {
            return;
        }
        $session = DB::table('checkout_sessions')->where('id', $sessionId)
            ->first(['organization_id', 'brand_id', 'ip_hash', 'terms_accepted_at']);
        if ($session === null || $session->terms_accepted_at === null) {
            return;
        }

        $versionIds = DB::table('legal_documents')
            ->where('organization_id', $session->organization_id)
            ->where(fn ($q) => $q->where('brand_id', $session->brand_id)->orWhereNull('brand_id'))
            ->whereIn('kind', ['terms', 'privacy'])
            ->whereNull('deleted_at')
            ->whereNotNull('published_version_id')
            ->pluck('published_version_id');

        foreach ($versionIds as $versionId) {
            DB::table('legal_acceptances')->insert([
                'id' => (string) Str::uuid(),
                'organization_id' => (string) $session->organization_id,
                'legal_document_version_id' => (string) $versionId,
                'customer_id' => (string) $customer->id,
                'user_id' => (string) $userId,
                'context' => 'checkout',
                'checkout_session_id' => $sessionId,
                'ip_hash' => $session->ip_hash,
                'user_agent_hash' => null,
                'created_at' => now(),
            ]);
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
