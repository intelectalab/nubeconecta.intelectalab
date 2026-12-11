<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Services;

use App\Modules\Tenancy\Events\TenantSignupEmailVerified;
use App\Modules\Tenancy\Events\TenantSignupReceived;
use App\Modules\Tenancy\Jobs\ProvisionTenant;
use App\Modules\Tenancy\Mail\TenantSignupVerificationMail;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Models\TenantSignup;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Registro de inquilinos desde la web comercial (M-TEN, F1): verificación de
 * subdominio, alta idempotente con verificación de correo y, si la aprobación es
 * automática, encolado del aprovisionamiento. No maneja contraseñas.
 */
final class TenantSignupService
{
    public function __construct(
        private readonly CurrentOrganization $current,
        private readonly SettingsReader $settings,
    ) {}

    public const SUBDOMAIN_RE = '/^[a-z0-9]([a-z0-9-]{1,28}[a-z0-9])$/';

    /** @return array{available:bool,reason:?string} */
    public function subdomainAvailability(string $subdomain): array
    {
        $subdomain = strtolower(trim($subdomain));
        if (preg_match(self::SUBDOMAIN_RE, $subdomain) !== 1) {
            return ['available' => false, 'reason' => 'invalid_format'];
        }
        if (in_array($subdomain, $this->reservedSubdomains(), true)) {
            return ['available' => false, 'reason' => 'reserved'];
        }
        $takenByAccount = TenantAccount::query()->where('subdomain', $subdomain)->exists();
        $takenBySignup = TenantSignup::query()
            ->where('subdomain', $subdomain)
            ->whereIn('status', ['received', 'email_pending', 'provisioning', 'provisioned'])
            ->exists();
        if ($takenByAccount || $takenBySignup) {
            return ['available' => false, 'reason' => 'taken'];
        }

        return ['available' => true, 'reason' => null];
    }

    /**
     * Alta idempotente del registro. Devuelve el registro (nuevo o el existente
     * con la misma Idempotency-Key). Lanza ProblemException 422 si el subdominio
     * o el plan no sirven.
     *
     * @param  array<string,mixed>  $data
     */
    public function register(array $data, string $idempotencyKey, ?string $ipHash = null): TenantSignup
    {
        $orgId = $this->current->id();

        $existing = TenantSignup::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return $existing;   // reintento del mismo registro: no crea otro
        }

        $subdomain = strtolower(trim((string) ($data['subdomain'] ?? '')));
        $availability = $this->subdomainAvailability($subdomain);
        if (! $availability['available']) {
            // Correo o subdominio ya usado → se marca duplicate (no es un error del cliente nuevo).
            if ($availability['reason'] === 'taken') {
                $dupe = $this->persist($data, $idempotencyKey, $ipHash, 'duplicate');
                TenantSignupReceived::dispatch($orgId, $dupe->id);

                return $dupe;
            }
            throw ProblemException::validation(['subdomain' => ['El subdominio no es válido o está reservado.']]);
        }

        $plan = $this->resolvePublicPlan($data['saas_plan_id'] ?? null);

        $signup = DB::transaction(function () use ($data, $idempotencyKey, $ipHash, $plan): TenantSignup {
            $signup = $this->persist($data, $idempotencyKey, $ipHash, 'email_pending', $plan?->id);
            $this->sendVerificationEmail($signup);

            return $signup;
        });

        TenantSignupReceived::dispatch($orgId, $signup->id);

        return $signup;
    }

    /** Verifica el token firmado del correo y, con aprobación automática, encola el aprovisionamiento. */
    public function verifyEmail(string $token): TenantSignup
    {
        $signup = $this->parseVerificationToken($token);

        if ($signup->status === 'provisioned' || $signup->email_verified_at !== null) {
            return $signup;   // ya verificado: idempotente
        }
        if (! in_array($signup->status, ['email_pending', 'received'], true)) {
            throw ProblemException::validation(['token' => ['Este registro no admite verificación.']]);
        }

        $orgId = $signup->organization_id;
        $autoApprove = $this->settings->bool('tenancy.signup.auto_approve', true);

        DB::transaction(function () use ($signup, $autoApprove): void {
            $signup->forceFill([
                'email_verified_at' => now(),
                'status' => $autoApprove ? 'provisioning' : 'received',
            ])->save();
        });

        TenantSignupEmailVerified::dispatch($orgId, $signup->id);

        if ($autoApprove) {
            ProvisionTenant::dispatch($orgId, $signup->id);
        }

        return $signup->refresh();
    }

    // --- Tokens de verificación (sin estado: firmados con app.key) ---------

    public function makeVerificationToken(TenantSignup $signup): string
    {
        $hours = max(1, $this->settings->int('tenancy.signup.email_token_hours', 24));
        $expires = now()->addHours($hours)->getTimestamp();
        $payload = $signup->id.'.'.$expires;

        return $payload.'.'.hash_hmac('sha256', $payload.'|'.strtolower($signup->contact_email), (string) config('app.key'));
    }

    public function parseVerificationToken(string $token): TenantSignup
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw ProblemException::validation(['token' => ['Token de verificación inválido.']]);
        }
        [$id, $expires, $mac] = $parts;
        if (! ctype_digit($expires) || (int) $expires < now()->getTimestamp()) {
            throw ProblemException::validation(['token' => ['El enlace de verificación venció.']]);
        }
        // El token se verifica fuera de sesión: sin scope de organización.
        $signup = TenantSignup::query()->withoutGlobalScope('organization')->find($id);
        if ($signup === null) {
            throw ProblemException::validation(['token' => ['Token de verificación inválido.']]);
        }
        $expected = hash_hmac('sha256', $id.'.'.$expires.'|'.strtolower($signup->contact_email), (string) config('app.key'));
        if (! hash_equals($expected, $mac)) {
            throw ProblemException::validation(['token' => ['Token de verificación inválido.']]);
        }
        // Restaura el scope a la organización operadora del registro.
        $this->current->set($signup->organization_id);

        return $signup;
    }

    // --- Internos ----------------------------------------------------------

    /** @param array<string,mixed> $data */
    private function persist(array $data, string $idempotencyKey, ?string $ipHash, string $status, ?string $planId = null): TenantSignup
    {
        return TenantSignup::query()->create([
            'source' => $data['source'] ?? 'website',
            'contact_name' => $data['contact_name'],
            'contact_email' => strtolower((string) $data['contact_email']),
            'contact_phone' => $data['contact_phone'],
            'company_name' => $data['company_name'],
            'customer_count_range' => $data['customer_count_range'],
            'country' => strtoupper((string) ($data['country'] ?? 'PE')),
            'tax_id' => $data['tax_id'] ?? null,
            'subdomain' => strtolower(trim((string) $data['subdomain'])),
            'saas_plan_id' => $planId ?? ($data['saas_plan_id'] ?? null),
            'billing_cycle' => $data['billing_cycle'] ?? 'monthly',
            'extra_customer_blocks' => (int) ($data['extra_customer_blocks'] ?? 0),
            'status' => $status,
            'legal_document_version_ids' => $data['legal_document_version_ids'] ?? [],
            'utm' => $data['utm'] ?? [],
            'ip_hash' => $ipHash,
            'idempotency_key' => $idempotencyKey,
        ]);
    }

    private function sendVerificationEmail(TenantSignup $signup): void
    {
        $hours = max(1, $this->settings->int('tenancy.signup.email_token_hours', 24));
        $token = $this->makeVerificationToken($signup);
        $base = (string) $this->settings->get('tenancy.signup.verify_url', 'https://www.nubeconecta.com/verificar');
        $url = $base.(str_contains($base, '?') ? '&' : '?').'token='.urlencode($token);
        $brand = (string) config('hub.portal.brand', 'NubeConecta');

        Mail::to($signup->contact_email)->send(new TenantSignupVerificationMail(
            recipientName: $signup->contact_name,
            companyName: $signup->company_name,
            url: $url,
            expiresIn: $hours.' horas',
            brand: $brand,
        ));
    }

    private function resolvePublicPlan(mixed $planId): ?SaasPlan
    {
        if ($planId === null || $planId === '') {
            return null;   // el plan puede elegirse después; no es obligatorio en el registro
        }
        $plan = SaasPlan::query()->where('id', $planId)->where('is_public', true)->where('status', 'active')->first();
        if ($plan === null) {
            throw ProblemException::validation(['saas_plan_id' => ['El plan elegido no está disponible.']]);
        }

        return $plan;
    }

    /** @return list<string> */
    private function reservedSubdomains(): array
    {
        $value = $this->settings->get('tenancy.signup.reserved_subdomains', ['www', 'app', 'api', 'admin', 'portal', 'panel', 'mail', 'static', 'cdn', 'status']);

        return is_array($value) ? array_map('strval', $value) : [];
    }
}
