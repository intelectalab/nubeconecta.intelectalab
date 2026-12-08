<?php

declare(strict_types=1);

namespace App\Modules\Services\Http\Controllers\Portal;

use App\Modules\Customers\Support\PortalCustomer;
use App\Modules\Services\Models\Service;
use App\Modules\Vault\Models\Secret;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Entrega al cliente la contraseña de acceso a su servicio (VPS) desde el portal.
 * Solo el dueño del servicio; el secreto debe pertenecer a su cliente y a ESTE
 * servicio. Devuelve la contraseña una vez (sin caché) y deja bitácora.
 */
final class PortalServiceAccessController
{
    public function __construct(private readonly VaultService $vault) {}

    public function reveal(Request $request, string $id): JsonResponse
    {
        $customerId = PortalCustomer::id($request);
        $service = Service::query()->where('customer_id', $customerId)->findOrFail($id);
        $custom = (array) $service->custom;

        $vaultSecretId = trim((string) ($custom['vps_vault_secret_id'] ?? ''));
        if ($vaultSecretId === '') {
            throw new ProblemException(404, 'no_credential', 'Este servicio aún no tiene credenciales disponibles.');
        }

        // Defensa en profundidad: el secreto debe ser de este cliente y de este servicio.
        $secret = Secret::query()->where('id', $vaultSecretId)->where('customer_id', $customerId)
            ->where('owner_type', 'service')->where('owner_id', $service->id)->first();
        if ($secret === null) {
            throw new ProblemException(404, 'no_credential', 'Este servicio aún no tiene credenciales disponibles.');
        }

        $password = $this->vault->revealForOwner($secret, $request->user(), $request);

        return response()->json([
            'data' => [
                'username' => $custom['vps_user'] ?? 'root',
                'ip' => $custom['vps_ip'] ?? null,
                'password' => $password,
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
