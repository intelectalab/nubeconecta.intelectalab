<?php

declare(strict_types=1);

namespace App\Modules\Domains\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Dominio en el portal del cliente: solo datos propios del dominio y su
 * vencimiento. Sin registrador, cuenta de proveedor, modo de sincronización ni
 * otros datos internos.
 */
final class PortalDomainResource extends JsonResource
{
    /**
     * El cliente puede cambiar los DNS desde el portal solo si: el dominio está activo,
     * la cuenta tiene escritura habilitada y conector, y el usuario tiene el permiso de
     * operación de dominio (P1: customer_user lo tiene denegado, así que no ve el editor).
     */
    private function canManageDns(Request $request): bool
    {
        $account = $this->relationLoaded('providerAccount') ? $this->providerAccount : null;
        if ($account === null || ! (bool) $account->write_enabled || empty($account->connector) || $this->status !== 'active') {
            return false;
        }
        $user = $request->user();

        return $user !== null && app(\App\Shared\Contracts\AccessControl::class)->allows($user, 'portal.domain_operation.create');
    }

    public function toArray(Request $request): array
    {
        $expires = $this->registry_expires_at;
        $service = $this->relationLoaded('service') ? $this->service : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'tld' => $this->tld,
            'status' => $this->status,
            'registered_at' => $this->registered_at?->toDateString(),
            'registry_expires_at' => $expires?->toDateString(),
            'commercial_due_date' => $service?->commercial_due_date === null ? null : substr((string) $service->commercial_due_date, 0, 10),
            'days_remaining' => $expires === null ? null : (int) now()->startOfDay()->diffInDays($expires->copy()->startOfDay(), false),
            'auto_renew' => (bool) $this->auto_renew,
            'nameservers' => $this->nameservers ?? [],
            'can_manage_dns' => $this->canManageDns($request),
            'hosting_nameservers' => array_values(array_filter((array) config('hub.registrars.default_nameservers', []))),
            'service' => $service === null ? null : ['id' => $service->id, 'code' => $service->code, 'label' => $service->label, 'status' => $service->status],
        ];
    }
}
