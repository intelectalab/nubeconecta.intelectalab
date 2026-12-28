<?php

declare(strict_types=1);

namespace App\Modules\Sales\Listeners;

use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Services\PortalAccessService;
use App\Modules\Sales\Events\LeadWon;
use App\Modules\Sales\Models\Lead;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Flujo real de alta: solicitud web → prospecto → se activa el cliente (conversión).
 * Al ganar el prospecto, da acceso al portal al contacto con el correo de la
 * solicitud y dispara la invitación (enlace de un solo uso para crear la
 * contraseña), igual que ya hace el checkout público. Reusa
 * PortalAccessService::grant, así que el correo y el enlace son los mismos que
 * ya funcionan.
 *
 * Best-effort e idempotente: corre tras el commit (LeadWon es
 * ShouldDispatchAfterCommit), nunca deshace la conversión ni duplica cuentas.
 * No hace nada si el contacto no tiene correo, ya tiene acceso, o el correo ya
 * es usuario del sistema.
 */
final class GrantPortalAccessOnConversion
{
    public function __construct(
        private readonly PortalAccessService $portal,
        private readonly CurrentOrganization $organization,
    ) {}

    public function handle(LeadWon $event): void
    {
        $this->organization->set($event->organizationId);

        $lead = Lead::query()->find($event->id);
        if ($lead === null || $lead->customer_id === null) {
            return;
        }

        // El contacto del comprador: el del correo de la solicitud web; si no, el primario.
        $email = $lead->email !== null ? mb_strtolower($lead->email) : '';
        $contact = $email !== ''
            ? Contact::query()->where('customer_id', $lead->customer_id)->whereRaw('lower(email) = ?', [$email])->first()
            : null;
        $contact ??= Contact::query()->where('customer_id', $lead->customer_id)->where('is_primary', true)->first();

        // Nada que hacer: sin contacto, sin correo, o ya tiene cuenta de portal.
        if ($contact === null || $contact->user_id !== null || (string) $contact->email === '') {
            return;
        }

        try {
            $this->portal->grant($contact, 'customer_admin');
        } catch (Throwable $e) {
            // El correo ya es usuario, falta rol customer_admin, etc.: no romper la conversión.
            Log::warning('No se pudo dar acceso al portal al convertir el prospecto', [
                'lead_id' => $event->id,
                'customer_id' => $lead->customer_id,
                'contact_id' => $contact->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
