<?php

declare(strict_types=1);

namespace App\Modules\Domains\Http\Controllers\Portal;

use App\Modules\Customers\Support\PortalCustomer;
use App\Modules\Domains\Http\Resources\PortalDomainOperationResource;
use App\Modules\Domains\Models\Domain;
use App\Modules\Domains\Models\DomainOperation;
use App\Modules\Domains\Services\DomainOperationService;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Operaciones de dominio del cliente desde el portal (PRT). Solo sobre sus propios
 * dominios; solo cliente administrador (permiso portal.domain_operation.create).
 */
final class PortalDomainOperationController
{
    /** Tipos que el cliente puede pedir (transfer_in lo registra soporte). */
    private const TYPES = ['contact_change', 'owner_change', 'nameserver_change', 'transfer_out', 'renewal'];

    public function __construct(private readonly DomainOperationService $ops) {}

    /** GET /portal/domain-operations — "Mis solicitudes". */
    public function index(Request $request): JsonResponse
    {
        $customerId = PortalCustomer::id($request);
        $query = DomainOperation::query()->whereHas('domain', fn (Builder $d) => $d->where('customer_id', $customerId));

        return CursorPagination::respond($query, $request, ['created_at', 'status', 'type'], PortalDomainOperationResource::class, 'created_at');
    }

    /** POST /portal/domains/{id}/operations */
    public function store(Request $request, string $id): JsonResponse
    {
        $customerId = PortalCustomer::id($request);
        $domain = Domain::query()->where('customer_id', $customerId)->findOrFail($id);

        $data = $request->validate([
            'type' => ['required', 'string', 'in:'.implode(',', self::TYPES)],
            'contacts' => ['sometimes', 'array'],
            'nameservers' => ['sometimes', 'array', 'min:2', 'max:4'],
            'nameservers.*' => ['string', 'max:253'],
            'new_holder' => ['sometimes', 'array'],
            'accept_impact_warning' => ['sometimes', 'boolean'],
        ]);

        if ($data['type'] === 'nameserver_change' && ($data['accept_impact_warning'] ?? false) !== true) {
            throw ProblemException::validation(['accept_impact_warning' => ['Debes aceptar el aviso de impacto en sitio y correo.']]);
        }

        $payload = array_filter([
            'contacts' => $data['contacts'] ?? null,
            'nameservers' => $data['nameservers'] ?? null,
            'new_holder' => $data['new_holder'] ?? null,
            'accept_impact_warning' => $data['accept_impact_warning'] ?? null,
        ], static fn ($v) => $v !== null);

        $op = $this->ops->request(
            $domain,
            $data['type'],
            $payload,
            $request->header('Idempotency-Key'),
            fromPortal: true,
            userId: $request->user()?->id,
            contactId: null,
        );

        return (new PortalDomainOperationResource($op))->response()->setStatusCode(201);
    }

    /** POST /portal/domain-operations/{id}/cancel */
    public function cancel(Request $request, string $id): PortalDomainOperationResource
    {
        $customerId = PortalCustomer::id($request);
        $op = DomainOperation::query()->whereHas('domain', fn (Builder $d) => $d->where('customer_id', $customerId))->findOrFail($id);

        return new PortalDomainOperationResource($this->ops->cancel($op, $op->version, null));
    }
}
