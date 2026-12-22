<?php

declare(strict_types=1);

namespace App\Modules\Domains\Http\Controllers;

use App\Modules\Domains\Http\Resources\DomainOperationResource;
use App\Modules\Domains\Models\Domain;
use App\Modules\Domains\Models\DomainOperation;
use App\Modules\Domains\Services\DomainOperationService;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Operaciones de dominio desde el panel (DOM). Permisos en las rutas. */
final class DomainOperationController
{
    private const TYPES = ['contact_change', 'owner_change', 'nameserver_change', 'transfer_out', 'transfer_in', 'renewal'];

    public function __construct(private readonly DomainOperationService $ops) {}

    public function index(Request $request): JsonResponse
    {
        $query = DomainOperation::query();
        foreach (['domain_id'] as $column) {
            $value = $request->query($column);
            if (is_string($value) && Str::isUuid($value)) { $query->where($column, $value); }
        }
        $status = $request->query('status');
        if (is_string($status) && in_array($status, ['requested', 'email_confirmed', 'in_review', 'sent', 'completed', 'rejected', 'cancelled'], true)) {
            $query->where('status', $status);
        }
        $type = $request->query('type');
        if (is_string($type) && in_array($type, self::TYPES, true)) { $query->where('type', $type); }

        return CursorPagination::respond($query, $request, ['created_at', 'status', 'type'], DomainOperationResource::class, 'created_at');
    }

    public function show(string $id): DomainOperationResource
    {
        return new DomainOperationResource(DomainOperation::query()->findOrFail($id));
    }

    /** POST /admin/domains/{id}/operations */
    public function store(Request $request, string $id): JsonResponse
    {
        $domain = Domain::query()->findOrFail($id);
        $data = $request->validate([
            'type' => ['required', 'string', 'in:'.implode(',', self::TYPES)],
            'payload' => ['sometimes', 'array'],
        ]);
        $op = $this->ops->request(
            $domain,
            $data['type'],
            $data['payload'] ?? [],
            $request->header('Idempotency-Key'),
            fromPortal: false,
            userId: $request->user()?->id,
            contactId: null,
        );

        return (new DomainOperationResource($op))->response()->setStatusCode(201);
    }

    public function approve(Request $request, string $id): DomainOperationResource
    {
        $op = DomainOperation::query()->findOrFail($id);

        return new DomainOperationResource($this->ops->approve($op, $request->integer('version', $op->version)));
    }

    public function complete(Request $request, string $id): DomainOperationResource
    {
        $op = DomainOperation::query()->findOrFail($id);

        return new DomainOperationResource($this->ops->complete($op, $request->integer('version', $op->version)));
    }

    public function reject(Request $request, string $id): DomainOperationResource
    {
        $op = DomainOperation::query()->findOrFail($id);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        return new DomainOperationResource($this->ops->reject($op, $request->integer('version', $op->version), $data['reason']));
    }

    public function cancel(Request $request, string $id): DomainOperationResource
    {
        $op = DomainOperation::query()->findOrFail($id);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        return new DomainOperationResource($this->ops->cancel($op, $request->integer('version', $op->version), $data['reason']));
    }
}
