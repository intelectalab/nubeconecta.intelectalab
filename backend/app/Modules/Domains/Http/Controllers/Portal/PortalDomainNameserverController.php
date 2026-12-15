<?php

declare(strict_types=1);

namespace App\Modules\Domains\Http\Controllers\Portal;

use App\Modules\Customers\Support\PortalCustomer;
use App\Modules\Domains\Models\Domain;
use App\Modules\Domains\Services\RegistrarSyncService;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

        $result = $sync->applyNameservers($domain, $data['mode'] === 'custom' ? $data['nameservers'] : null);
        if (! ($result['ok'] ?? false)) {
            throw ProblemException::badRequest($result['error'] ?? 'No se pudo cambiar los servidores DNS.');
        }

        return response()->json(['data' => ['nameservers' => $result['nameservers']]]);
    }
}
