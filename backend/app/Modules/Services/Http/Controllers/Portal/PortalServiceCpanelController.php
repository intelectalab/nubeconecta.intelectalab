<?php

declare(strict_types=1);

namespace App\Modules\Services\Http\Controllers\Portal;

use App\Modules\Customers\Support\PortalCustomer;
use App\Modules\Inventory\Models\HostingAccount;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Modules\Services\Models\Service;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Entrar a cPanel con un clic": el dueño del servicio obtiene una URL de sesión
 * de un solo uso (WHM create_user_session) para abrir su panel sin contraseña.
 * Servicio ajeno => 404 (sin IDOR). La URL no se registra ni se cachea.
 */
final class PortalServiceCpanelController
{
    public function open(Request $request, string $id, OrgConnectorGateways $gateways, AuditLogger $audit): JsonResponse
    {
        $customerId = PortalCustomer::id($request);
        $service = Service::query()->where('customer_id', $customerId)->findOrFail($id);

        $account = HostingAccount::query()->where('service_id', $service->id)->first();
        if ($account === null || $account->status !== 'active') {
            throw new ProblemException(404, 'no_hosting_account', 'Este servicio todavía no tiene un panel de hosting disponible.');
        }

        // Aprovisionamiento POR ORGANIZACIÓN: el SSO usa el WHM de la ORG del servicio
        // (credenciales de su Bóveda), nunca el WHM global del operador. Sin cuenta propia
        // habilitada no se abre sesión: jamás se cae a la cuenta de otra organización.
        $whm = $gateways->whmForOrg((string) $service->organization_id);
        if ($whm === null) {
            throw new ProblemException(502, 'cpanel_unavailable', 'No pudimos abrir tu panel de hosting en este momento. Inténtalo de nuevo en unos minutos.');
        }

        $result = $whm->createUserSession((string) $account->username);
        $url = $result['url'] ?? null;
        if (! $result['ok'] || ! is_string($url) || $url === '') {
            throw new ProblemException(502, 'cpanel_session_failed', 'No pudimos abrir tu panel de hosting en este momento. Inténtalo de nuevo en unos minutos.');
        }

        $audit->record('service.cpanel_session.open', 'service', (string) $service->id, null, null, ['username' => $account->username], $customerId);

        return response()->json(['data' => ['url' => $url]])->header('Cache-Control', 'no-store');
    }
}
