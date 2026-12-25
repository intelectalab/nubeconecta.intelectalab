<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Models\User;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Services\AuthSessionManager;
use App\Modules\Identity\Services\LoginService;
use App\Modules\Identity\Services\MfaService;
use App\Modules\Identity\Services\PasswordService;
use App\Modules\Identity\Services\SecurityPolicy;
use App\Shared\Audit\AuditLogger;
use App\Shared\Authorization\ImpersonationState;
use App\Shared\Authorization\TenantImpersonationState;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * /api/v1/auth: login en dos pasos (credenciales → MFA si el usuario lo tiene
 * activo), logout y me. Sanctum SPA: el cliente pide antes GET /sanctum/csrf-cookie.
 */
final class AuthController
{
    public function __construct(
        private readonly AuthSessionManager $sessions,
        private readonly SecurityPolicy $policy,
        private readonly AuditLogger $audit,
        private readonly CurrentOrganization $organization,
    ) {}

    public function login(Request $request, LoginService $login): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        $user = $login->attempt($data['email'], $data['password']);

        // Multitenancy Fase 1: el login resolvió al usuario sin scope; fijamos su
        // organización para que el resto del request (sesión, me, permisos) aísle
        // correctamente sus datos.
        $this->organization->set($user->organization_id);

        if ($user->hasMfa()) {
            $request->session()->put(AuthSessionManager::MFA_PENDING_KEY, [
                'user_id' => $user->id,
                'expires_at' => now()->addMinutes((int) config('hub.auth.mfa_pending_minutes'))->getTimestamp(),
            ]);

            return response()->json(['data' => ['mfa_required' => true, 'methods' => $this->mfaMethodsFor($user)]]);
        }

        $this->sessions->start($user, $request, mfaVerified: false);
        $this->audit->record('user.logged_in', 'user', $user->id, null, null, ['mfa' => false]);

        return response()->json(['data' => ['mfa_required' => false, 'user' => $this->mePayload($user, $request)]]);
    }

    public function verifyMfa(Request $request, MfaService $mfa): JsonResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(['totp', 'recovery', 'email'])],
            'code' => ['required', 'string', 'max:64'],
        ]);

        $pending = $request->session()->get(AuthSessionManager::MFA_PENDING_KEY);
        // Multitenancy Fase 1: el usuario pendiente puede ser de cualquier inquilino;
        // se resuelve sin el filtro global (su id es único en todo el sistema).
        $user = is_array($pending) && ($pending['expires_at'] ?? 0) > now()->getTimestamp()
            ? User::query()->withoutGlobalScope('organization')->find($pending['user_id'])
            : null;

        if ($user === null || ! $user->isActive() || ! $user->hasMfa()) {
            $request->session()->forget(AuthSessionManager::MFA_PENDING_KEY);
            throw ValidationException::withMessages(['code' => [__('problems.invalid_credentials')]]);
        }

        // Fijada la organización del usuario antes de crear la sesión y el payload.
        $this->organization->set($user->organization_id);

        // Incremento atómico (Redis INCR): cuenta el intento ANTES de verificar y decide
        // con el valor devuelto, cerrando la carrera entre comprobar y registrar — varios
        // intentos concurrentes ya no pueden exceder mfa_max_attempts (fuerza bruta del código).
        $limiterKey = 'identity:mfa-verify:'.$user->id;
        $attempts = RateLimiter::hit($limiterKey, (int) config('hub.auth.mfa_pending_minutes') * 60);
        if ($attempts > (int) config('hub.auth.mfa_max_attempts')) {
            $request->session()->forget(AuthSessionManager::MFA_PENDING_KEY);
            throw ValidationException::withMessages(['code' => [__('problems.invalid_mfa_code')]]);
        }

        $ok = match ($data['method']) {
            'recovery' => $mfa->verifyRecoveryCode($user, $data['code']),
            'email' => $mfa->verifyEmailCode($user, $data['code']),
            default => $mfa->verifyTotp($user, $data['code']),
        };

        if (! $ok) {
            $this->audit->record('user.mfa_failed', 'user', $user->id, null, null, ['method' => $data['method']], actor: ['type' => 'user', 'id' => $user->id]);
            throw ValidationException::withMessages(['code' => [__('problems.invalid_mfa_code')]]);
        }

        RateLimiter::clear($limiterKey);
        $this->sessions->start($user, $request, mfaVerified: true);
        $this->audit->record('user.logged_in', 'user', $user->id, null, null, ['mfa' => true, 'method' => $data['method']]);

        return response()->json(['data' => ['mfa_required' => false, 'user' => $this->mePayload($user, $request)]]);
    }

    /** POST /auth/mfa/email: envía un código al correo del usuario que quedó pendiente de 2FA en el login. */
    public function sendMfaEmail(Request $request, MfaService $mfa): JsonResponse
    {
        $pending = $request->session()->get(AuthSessionManager::MFA_PENDING_KEY);
        $user = is_array($pending) && ($pending['expires_at'] ?? 0) > now()->getTimestamp()
            ? User::query()->withoutGlobalScope('organization')->find($pending['user_id'])
            : null;

        if ($user === null || ! $user->isActive() || ! $user->hasMfa()) {
            $request->session()->forget(AuthSessionManager::MFA_PENDING_KEY);
            throw ValidationException::withMessages(['code' => [__('problems.invalid_credentials')]]);
        }

        $this->organization->set($user->organization_id);
        $sent = $mfa->sendEmailCode($user);

        // No revelamos si el correo existe ni si se reenvió; la respuesta es siempre la misma.
        return response()->json(['data' => ['sent' => $sent]]);
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();
        $this->audit->record('user.logged_out', 'user', $user?->getAuthIdentifier());
        $this->sessions->end($request);

        return response()->noContent();
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $this->mePayload($user, $request)]);
    }

    /** GET /auth/password-policy: reglas vigentes para el formulario de cambio. */
    public function passwordPolicy(): JsonResponse
    {
        return response()->json(['data' => [
            'min_length' => $this->policy->passwordMinLength(),
            'complexity' => $this->policy->passwordComplexity(),
            'expiry_days' => $this->policy->passwordExpiryDays(),
            'history_count' => $this->policy->passwordHistoryCount(),
        ]]);
    }

    /** POST /auth/password/change: contraseña actual + nueva según la política. */
    public function changePassword(Request $request, PasswordService $passwords): Response
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:1024'],
            'password' => ['required', 'string', 'max:1024', 'confirmed', $this->policy->passwordRule()],
        ]);
        /** @var User $user */
        $user = $request->user();
        $passwords->change($user, $data['current_password'], $data['password'], $request);

        return response()->noContent();
    }

    /**
     * Métodos de 2FA ofrecidos en el login: el propio del usuario (TOTP), recuperación y —
     * para todos los que tengan correo— el código por correo.
     *
     * @return list<string>
     */
    private function mfaMethodsFor(User $user): array
    {
        $methods = [$user->mfa_method, 'recovery'];
        if ($user->email !== null && $user->email !== '' && app(MfaService::class)->emailAllowed($user)) {
            $methods[] = 'email';
        }

        return array_values(array_filter($methods));
    }

    /** @return array<string, mixed> */
    private function mePayload(User $user, Request $request): array
    {
        // "Entrar a ver el tenant": si hay una vista de inquilino activa, el panel
        // se muestra con la organización del inquilino (menú y funciones del inquilino),
        // conservando los permisos del superadmin. El backend ya bloquea las escrituras.
        // Las vistas de impersonación (ver cliente / entrar al inquilino) viven en la
        // sesión. Sin store de sesión (login desde un host no "stateful" de Sanctum,
        // o petición por token) leerla lanzaría "Session store not set on request" (500).
        // Igual que ApplyTenantImpersonation y EnsureActiveSession: sin sesión, no hay vista.
        $hasSession = $request->hasSession();
        $tenantImp = ($user->type === 'staff' && $hasSession)
            ? TenantImpersonationState::current($request->session())
            : null;
        $org = Organization::query()->find($tenantImp['organization_id'] ?? $user->organization_id);

        // Los gates de seguridad personal (2FA y cambio de contraseña) se evalúan contra
        // la organización REAL del usuario, no la del inquilino que esté viendo: de lo
        // contrario, al entrar a ver un inquilino se exigiría alta de 2FA indebidamente.
        [$required, $changeRequired] = $this->organization->runAs($user->organization_id, fn (): array => [
            $this->policy->mfaRequiredFor($user),
            $this->policy->passwordChangeRequired($user),
        ]);

        // Tipo de cambio USD↔PEN configurable (ajuste de la org de la sesión). El panel
        // lo usa para consolidar "Todo en S/ / US$" con la tasa real y no un valor fijo
        // en el código (regla 1: ningún valor de negocio hardcodeado).
        $exchangeRate = $org === null
            ? 3.75
            : (float) $this->organization->runAs($org->id, static fn (): mixed => app(SettingsReader::class)->get('tenancy.public.usd_pen_rate', 3.75));

        return (new UserResource($user->load('roles')))->resolve() + [
            'permissions' => $user->permissionCodes(),
            // La organización de la sesión: separa menús de operador (Plataforma) de los
            // del inquilino (Mi sitio, Mi suscripción, Soporte NubeConecta). El backend ya
            // aplica permisos/policies; el frontend solo oculta lo que no corresponde.
            'organization' => $org === null ? null : [
                'id' => $org->id,
                'name' => $org->name,
                'kind' => $org->kind,
                'is_operator' => (bool) $org->is_operator,
                // Funciones efectivas (plan + complementos); el panel oculta lo que no incluye (W3).
                'features' => app(\App\Shared\Organization\TenantFeatures::class)->effective($org->id),
            ],
            'mfa' => [
                'enabled' => $user->hasMfa(),
                'method' => $user->mfa_method,
                'required' => $required,
                'enrollment_required' => $required && ! $user->hasMfa(),
            ],
            'password' => ['change_required' => $changeRequired],
            // Ajustes de visualización que el panel lee del backend (sin hardcodear).
            'display' => ['exchange_rate' => $exchangeRate],
            // Vista "ver como cliente" activa en esta sesión (el portal la muestra como banner de solo lectura).
            'impersonation' => ($user->type === 'staff' && $hasSession) ? ImpersonationState::current($request->session()) : null,
            // Vista "entrar a ver el tenant" activa (el panel la muestra como banner de solo lectura).
            'tenant_impersonation' => $tenantImp === null ? null : [
                'organization_id' => $tenantImp['organization_id'],
                'name' => $org?->name,
                'expires_at' => $tenantImp['expires_at'],
            ],
        ];
    }
}
