<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Listeners;

use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\PortalAccessService;
use App\Models\User;
use App\Modules\Work\Services\TaskService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * Al pagarse una factura del checkout de autoservicio de la web (custom.self_service):
 *  1) da acceso al portal al comprador (contacto + usuario cliente → dispara su
 *     invitación por correo, que es el flujo ya existente), y
 *  2) crea una tarea para que el admin ACTIVE el servicio (aprovisionamiento manual).
 * Idempotente: marca la factura (custom.self_service_fulfilled) para no repetir.
 */
final class FulfillSelfServiceCheckout implements ShouldQueue
{
    use InteractsWithQueue;

    public function __construct(
        private readonly PortalAccessService $portal,
        private readonly TaskService $tasks,
        private readonly CurrentOrganization $organization,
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
        if ($customer === null || $customer->email === null || $customer->email === '') {
            return;
        }

        DB::transaction(function () use ($invoice, $custom, $customer): void {
            // 1) Contacto primario con el correo del comprador (si no existe).
            $email = mb_strtolower((string) $customer->email);
            $contact = Contact::query()->where('customer_id', $customer->id)
                ->whereRaw('lower(email) = ?', [$email])->first();
            if ($contact === null) {
                $contact = new Contact;
                $contact->forceFill([
                    'customer_id' => $customer->id, 'name' => (string) $customer->legal_name,
                    'email' => $email, 'is_primary' => true, 'locale' => $customer->locale ?? 'es',
                ])->save();
            }

            // 2) Acceso al portal (crea el usuario cliente → invitación por correo). Idempotente.
            if ($contact->user_id === null && ! User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
                $this->portal->grant($contact, 'customer_admin');
            }

            // 3) Tarea para el admin: activar el servicio (aprovisionamiento manual).
            $domain = ! empty($custom['domain']) ? ' · dominio '.$custom['domain'] : '';
            $number = $invoice->fullNumber() ? ' ('.$invoice->fullNumber().')' : '';
            $this->tasks->create([
                'title' => 'Activar servicio comprado en línea'.$number,
                'description' => 'Compra directa pagada por '.$customer->legal_name.$domain.'. Crear el pedido/servicio y aprovisionar.',
                'priority' => 'high', 'customer_id' => $customer->id,
            ]);

            // 4) Marca la factura como cumplida (idempotencia).
            $invoice->forceFill(['custom' => $custom + ['self_service_fulfilled' => true]])->save();
        });
    }
}
