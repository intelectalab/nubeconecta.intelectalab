<?php

declare(strict_types=1);

namespace App\Modules\Services\Http\Controllers\Portal;

use App\Modules\Customers\Support\PortalCustomer;
use App\Modules\Identity\Services\MfaService;
use App\Modules\Services\Models\Service;
use App\Modules\Vault\Models\Secret;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Entrega al cliente la contraseña de acceso a su servicio (VPS) desde el portal.
 * Solo el dueño del servicio; el secreto debe pertenecer a su cliente y a ESTE
 * servicio. Antes de revelar exige verificar un código enviado al correo del
 * usuario (acción sensible): una llamada sin `code` envía el código; otra con
 * `code` válido lo verifica y revela la contraseña una vez (sin caché) y deja
 * bitácora.
 */
final class PortalServiceAccessController
{
    public function __construct(private readonly VaultService $vault) {}

    public function reveal(Request $request, string $id, MfaService $mfa): JsonResponse
    {
        $data = $request->validate(['code' => ['sometimes', 'nullable', 'string', 'max:16']]);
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

        $user = $request->user();
        $code = trim((string) ($data['code'] ?? ''));

        // Paso 1 (sin código): mandamos un código de un solo uso al correo del usuario.
        // Revelar una contraseña de acceso es una acción sensible y se confirma con 2FA por correo.
        if ($code === '') {
            $sent = $mfa->sendEmailCode($user);

            return response()->json(['data' => ['code_required' => true, 'sent' => $sent]]);
        }

        // Paso 2 (con código): debe ser válido y vigente para revelar.
        if (! $mfa->verifyEmailCode($user, $code)) {
            throw new ProblemException(422, 'invalid_mfa_code', 'El código no es válido o ya venció. Pide uno nuevo.');
        }

        $password = $this->vault->revealForOwner($secret, $user, $request);

        return response()->json([
            'data' => [
                'username' => $custom['vps_user'] ?? 'root',
                'ip' => $custom['vps_ip'] ?? null,
                'password' => $password,
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
