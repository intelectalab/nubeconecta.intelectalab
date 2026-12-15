<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Tenancy\Models\TenantSignup;
use App\Modules\Tenancy\Services\TenantSignupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Registro de inquilinos desde la web comercial (M-TEN, F1). La verificación de
 * subdominio y el alta exigen el token de servicio (`saas.service_token`); la
 * verificación de correo es abierta (el token firmado del correo es la credencial).
 */
final class SaasSignupController
{
    public function __construct(private readonly TenantSignupService $service) {}

    /** GET /public/saas/subdomain-availability?subdomain=... (token de servicio). */
    public function subdomainAvailability(Request $request): JsonResponse
    {
        $subdomain = (string) $request->query('subdomain', '');

        return response()->json(['data' => $this->service->subdomainAvailability($subdomain)]);
    }

    /** POST /public/saas/signups (token de servicio + Idempotency-Key). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'contact_name' => ['required', 'string', 'max:160'],
            'contact_email' => ['required', 'email', 'max:190'],
            'contact_phone' => ['required', 'string', 'max:40'],
            'company_name' => ['required', 'string', 'max:160'],
            'customer_count_range' => ['required', Rule::in(TenantSignup::CUSTOMER_COUNT_RANGES)],
            'country' => ['nullable', 'string', 'size:2'],
            'tax_id' => ['nullable', 'string', 'max:20'],
            'subdomain' => ['required', 'string', 'max:30'],
            'saas_plan_id' => ['nullable', 'uuid'],
            'billing_cycle' => ['nullable', Rule::in(['monthly', 'annual'])],
            'extra_customer_blocks' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'legal_document_version_ids' => ['nullable', 'array'],
            'legal_document_version_ids.*' => ['uuid'],
            'utm' => ['nullable', 'array'],
        ]);

        $idempotencyKey = trim((string) $request->header('Idempotency-Key')) ?: (string) Str::uuid();
        $ipHash = hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));

        $signup = $this->service->register($data, $idempotencyKey, $ipHash);

        return response()->json([
            'data' => [
                'id' => $signup->id,
                'status' => $signup->status,
                'subdomain' => $signup->subdomain,
            ],
        ], 202);
    }

    /** POST /public/saas/signups/verify-email (abierta; el token firmado es la credencial). */
    public function verifyEmail(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:255']]);
        $signup = $this->service->verifyEmail($data['token']);

        return response()->json(['data' => ['status' => $signup->status, 'subdomain' => $signup->subdomain]]);
    }
}
