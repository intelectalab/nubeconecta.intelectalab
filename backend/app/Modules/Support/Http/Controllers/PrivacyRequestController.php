<?php

declare(strict_types=1);

namespace App\Modules\Support\Http\Controllers;

use App\Modules\Support\Http\Resources\PrivacyRequestResource;
use App\Modules\Support\Models\PrivacyRequest;
use App\Modules\Support\Services\PrivacyRequestRegistrar;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Gestión de solicitudes ARCO del titular de datos (Ley 29733): registro,
 * verificación de identidad y respuesta/rechazo. El esquema impide responder o
 * rechazar sin verificar antes la identidad (CHECK en privacy_requests).
 */
final class PrivacyRequestController
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PrivacyRequestRegistrar $registrar,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = PrivacyRequest::query();
        foreach (['status', 'brand_id', 'request_type'] as $field) {
            if ($request->query($field) !== null && $request->query($field) !== '') {
                $query->where($field, $request->query($field));
            }
        }

        return CursorPagination::respond($query, $request, ['code', 'received_at', 'due_at'], PrivacyRequestResource::class, '-received_at');
    }

    public function show(string $id): PrivacyRequestResource
    {
        return new PrivacyRequestResource(PrivacyRequest::query()->findOrFail($id));
    }

    public function store(Request $request): JsonResponse
    {
        $org = app(CurrentOrganization::class)->id();
        $data = $request->validate([
            'brand_id' => ['required', 'uuid', Rule::exists('brands', 'id')->where('organization_id', $org)],
            'request_type' => ['required', Rule::in(['access', 'rectification', 'cancellation', 'opposition'])],
            'requester_name' => ['required', 'string', 'max:255'],
            'requester_email' => ['required', 'email', 'max:255'],
            'requester_document_type' => ['required', Rule::in(['dni', 'ce', 'passport', 'ruc'])],
            'requester_document_number' => ['required', 'string', 'max:40'],
            'customer_id' => ['nullable', 'uuid', Rule::exists('customers', 'id')->where('organization_id', $org)],
            'detail' => ['required', 'string'],
            'channel' => ['sometimes', Rule::in(['email', 'portal', 'web_form', 'phone', 'internal'])],
            'response_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
        ]);
        $brand = DB::table('brands')->where('id', $data['brand_id'])->where('organization_id', $org)->first()
            ?? throw ProblemException::validation(['brand_id' => ['La marca indicada no existe.']]);
        $responseDays = (int) ($data['response_days'] ?? config('hub.privacy.arco_response_days', 15));
        unset($data['response_days']);

        try {
            $record = $this->registrar->register($brand, $data, $responseDays);
        } catch (QueryException $exception) {
            if ((string) ($exception->errorInfo[0] ?? $exception->getCode()) === '23503') {
                throw ProblemException::validation(['reference' => ['La referencia indicada no existe.']]);
            }
            throw $exception;
        }

        return (new PrivacyRequestResource($record))->response()->setStatusCode(201);
    }

    /** Verifica la identidad del titular (requisito para responder o rechazar). */
    public function verifyIdentity(Request $request, string $id): PrivacyRequestResource
    {
        $record = PrivacyRequest::query()->findOrFail($id);
        $data = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        if (in_array($record->status, ['answered', 'rejected'], true)) {
            throw ProblemException::validation(['status' => ['La solicitud ya está cerrada.']]);
        }
        DB::transaction(function () use ($record, $data): void {
            VersionGuard::check($record, $data['version']);
            $before = $record->attributesToArray();
            $record->forceFill([
                'identity_verified_at' => $record->identity_verified_at ?? now(),
                'identity_verified_by' => $record->identity_verified_by ?? auth()->id(),
                'status' => $record->status === 'received' ? 'in_progress' : $record->status,
            ])->save();
            $this->audit->record('privacy_request.identity_verified', 'privacy_request', $record->id, $before, $record->refresh()->attributesToArray());
        });

        return new PrivacyRequestResource($record);
    }

    /** Respuesta oficial al titular (acceso/rectificación/…). Exige identidad verificada. */
    public function answer(Request $request, string $id): PrivacyRequestResource
    {
        return $this->resolve($request, $id, 'answered', 'privacy_request.answered');
    }

    /** Rechazo motivado (p. ej. fuera de alcance). El esquema también exige identidad verificada. */
    public function reject(Request $request, string $id): PrivacyRequestResource
    {
        return $this->resolve($request, $id, 'rejected', 'privacy_request.rejected');
    }

    private function resolve(Request $request, string $id, string $status, string $event): PrivacyRequestResource
    {
        $record = PrivacyRequest::query()->findOrFail($id);
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'response_summary' => ['required', 'string', 'min:1', 'max:5000'],
            'response_file_id' => ['nullable', 'uuid', Rule::exists('files', 'id')],
        ]);
        if (in_array($record->status, ['answered', 'rejected'], true)) {
            throw ProblemException::validation(['status' => ['La solicitud ya está cerrada.']]);
        }
        if ($record->identity_verified_at === null) {
            throw ProblemException::validation(['identity' => ['Verifica la identidad del titular antes de responder o rechazar.']]);
        }
        DB::transaction(function () use ($record, $data, $status, $event): void {
            VersionGuard::check($record, $data['version']);
            $before = $record->attributesToArray();
            $record->forceFill([
                'status' => $status,
                'response_summary' => $data['response_summary'],
                'response_file_id' => $data['response_file_id'] ?? null,
                'answered_at' => now(),
            ])->save();
            $this->audit->record($event, 'privacy_request', $record->id, $before, $record->refresh()->attributesToArray());
        });

        return new PrivacyRequestResource($record);
    }
}
