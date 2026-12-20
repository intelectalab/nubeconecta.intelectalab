<?php

declare(strict_types=1);

namespace App\Modules\Domains\Http\Controllers\Portal;

use App\Modules\Customers\Support\PortalCustomer;
use App\Modules\Domains\Models\Domain;
use App\Modules\Domains\Services\RegistrarSyncService;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * POST /api/v1/portal/domains/{id}/nameservers (portal.domain.view): cambio guiado de DNS.
 * mode=hosting aplica los DNS del hosting; mode=custom aplica los del cliente (2 a 4).
 * Un dominio ajeno responde 404.
 */
final class PortalDomainNameserverController
{
    public function update(Request $request, string $id, RegistrarSyncService $sync): JsonResponse
    {
        $domain = Domain::query()->where('customer_id', PortalCustomer::id($request))->findOrFail($id);

        $data = $request->validate([
            'mode' => ['required', 'in:hosting,custom'],
            'nameservers' => ['required_if:mode,custom', 'array', 'min:2', 'max:4'],
            'nameservers.*' => ['string', 'max:253', 'regex:/\A[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+\z/i'],
        ]);

        // Solo un dominio activo se gestiona desde el portal; para el resto, atención del operador (P4).
        if ($domain->status !== 'active') {
            throw new ProblemException(409, 'domain_not_active', 'Este dominio no está activo ahora mismo. Escríbenos y lo gestionamos por ti.');
        }

        $result = $sync->applyNameservers($domain, $data['mode'] === 'custom' ? $data['nameservers'] : null);
        if (! ($result['ok'] ?? false)) {
            // El detalle es lenguaje de operador (registrador, conector, «Servicios externos»): NO se
            // devuelve al cliente (regla 5); queda solo en el log para que el operador lo revise.
            Log::warning('Portal: no se pudo cambiar los nameservers.', ['domain_id' => (string) $domain->id, 'detail' => $result['error'] ?? null]);
            throw ProblemException::badRequest('No se pudo cambiar los servidores DNS. Si el problema continúa, escríbenos y lo revisamos.');
        }

        return response()->json(['data' => ['nameservers' => $result['nameservers']]]);
    }
}
