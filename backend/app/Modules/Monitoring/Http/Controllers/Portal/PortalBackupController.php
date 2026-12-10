<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Http\Controllers\Portal;

use App\Modules\Customers\Support\PortalCustomer;
use App\Modules\Monitoring\Http\Resources\PortalBackupPolicyResource;
use App\Modules\Monitoring\Http\Resources\PortalBackupRunResource;
use App\Modules\Monitoring\Models\BackupPolicy;
use App\Modules\Monitoring\Models\BackupRun;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/portal/backups (portal, user.type:customer): el cliente ve QUÉ se
 * respalda de SUS servicios (políticas) y sus puntos de restauración (corridas).
 * Scopeado al cliente de la sesión vía el servicio de la política (sin IDOR); no
 * expone datos internos de infraestructura (ubicación, credenciales, errores).
 */
final class PortalBackupController
{
    /** Políticas de respaldo de los servicios del cliente, con su último respaldo. */
    public function policies(Request $request): JsonResponse
    {
        $customerId = PortalCustomer::id($request);

        $query = BackupPolicy::query()
            ->whereHas('service', fn ($q) => $q->where('customer_id', $customerId))
            ->with(['service:id,label,code', 'latestRun']);

        return CursorPagination::respond($query, $request, ['created_at', 'name'], PortalBackupPolicyResource::class, 'name');
    }

    /** Corridas de respaldo (puntos de restauración) de los servicios del cliente. */
    public function runs(Request $request): JsonResponse
    {
        $customerId = PortalCustomer::id($request);
        $serviceId = trim((string) $request->query('service_id', ''));

        $query = BackupRun::query()
            ->whereHas('policy.service', fn ($q) => $q->where('customer_id', $customerId))
            ->when($serviceId !== '', fn ($q) => $q->whereHas('policy', fn ($p) => $p->where('service_id', $serviceId)))
            ->with(['policy:id,name,service_id', 'policy.service:id,label,code']);

        return CursorPagination::respond($query, $request, ['started_at', 'created_at', 'status'], PortalBackupRunResource::class, '-started_at');
    }
}
