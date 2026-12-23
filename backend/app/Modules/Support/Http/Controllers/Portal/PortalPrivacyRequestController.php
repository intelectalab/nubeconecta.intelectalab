<?php

declare(strict_types=1);

namespace App\Modules\Support\Http\Controllers\Portal;

use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Support\PortalCustomer;
use App\Modules\Support\Http\Resources\Portal\PortalPrivacyRequestResource;
use App\Modules\Support\Models\PrivacyRequest;
use App\Modules\Support\Services\PrivacyRequestRegistrar;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Solicitudes ARCO del titular desde el portal (Ley 29733): el cliente de la
 * sesión pide acceso, rectificación, cancelación u oposición sobre sus datos.
 * La identidad del titular sale de su propia cuenta (nunca campos libres de
 * servidor); el registro abre el ticket interno y el plazo legal (reusa el
 * mismo PrivacyRequestRegistrar que el panel y el formulario público).
 */
final class PortalPrivacyRequestController
{
    private const DOCUMENT_TYPES = ['dni', 'ce', 'passport', 'ruc'];

    public function __construct(private readonly PrivacyRequestRegistrar $registrar) {}

    public function index(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $query = PrivacyRequest::query()->where('customer_id', $customer->id);

        return CursorPagination::respond($query, $request, ['code', 'received_at', 'due_at'], PortalPrivacyRequestResource::class, '-received_at');
    }

    public function show(Request $request, string $id): PortalPrivacyRequestResource
    {
        $customer = $this->customer($request);
        $record = PrivacyRequest::query()->where('customer_id', $customer->id)->findOrFail($id);

        return new PortalPrivacyRequestResource($record);
    }

    public function store(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $documentType = strtolower((string) $customer->tax_id_type);
        if (! in_array($documentType, self::DOCUMENT_TYPES, true)) {
            throw ProblemException::validation(['requester_document_type' => ['Actualice el tipo de documento de su cuenta antes de registrar la solicitud.']]);
        }
        if (! $customer->legal_name || ! $customer->tax_id || ! $customer->email || ! $customer->origin_brand_id) {
            throw ProblemException::validation(['requester' => ['Complete los datos legales, correo y marca de origen de su cuenta antes de registrar la solicitud.']]);
        }

        $org = app(CurrentOrganization::class)->id();
        $data = $request->validate([
            'request_type' => ['required', Rule::in(['access', 'rectification', 'cancellation', 'opposition'])],
            'detail' => ['required', 'string', 'min:1', 'max:5000'],
        ]);

        $brand = DB::table('brands')->where('id', $customer->origin_brand_id)->where('organization_id', $org)->first();
        if ($brand === null) {
            throw ProblemException::validation(['requester' => ['La marca de origen de su cuenta no está disponible para registrar la solicitud.']]);
        }

        $attributes = [
            'request_type' => $data['request_type'],
            'requester_name' => $customer->legal_name,
            'requester_email' => $customer->email,
            'requester_document_type' => $documentType,
            'requester_document_number' => $customer->tax_id,
            'customer_id' => $customer->id,
            'detail' => $data['detail'],
            'channel' => 'portal',
        ];

        try {
            $record = $this->registrar->register($brand, $attributes, (int) config('hub.privacy.arco_response_days', 15));
        } catch (QueryException $exception) {
            if ((string) ($exception->errorInfo[0] ?? $exception->getCode()) === '23503') {
                throw ProblemException::validation(['reference' => ['La referencia indicada no existe.']]);
            }
            throw $exception;
        }

        return (new PortalPrivacyRequestResource($record))->response()->setStatusCode(201);
    }

    private function customer(Request $request): Customer
    {
        return Customer::query()->find(PortalCustomer::id($request))
            ?? throw ProblemException::forbidden('Su usuario no está vinculado a un cliente.');
    }
}
