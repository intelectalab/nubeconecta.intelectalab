<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Mail\PortalLinkMail;
use App\Modules\Tenancy\Support\TenantDomainHostResolver;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Credenciales del portal (clientes): invitación para crear la contraseña y
 * "olvidé mi contraseña". Los enlaces son de un solo uso (UserTokenService).
 */
final class PortalCredentialService
{
    public function __construct(
        private readonly UserTokenService $tokens,
        private readonly PasswordService $passwords,
        private readonly AuditLogger $audit,
    ) {}

    /** Envía (en cola) el correo de invitación con enlace nuevo; invalida el anterior. */
    public function sendInvitation(User $user): void
    {
        $this->issueInvitation($user);
    }

    /**
     * Emite un enlace de invitación nuevo (invalida el anterior), encola el correo
     * y devuelve el enlace para poder entregarlo a mano cuando no hay SMTP.
     *
     * @return array{link: string, expires_hours: int}
     */
    public function issueInvitation(User $user): array
    {
        $hours = max(1, (int) config('hub.auth.invitation_hours'));
        $token = $this->tokens->issue($user, UserTokenService::INVITATION);
        $link = PortalLinkMail::link('invitation', $token, 'portal', $this->portalBaseUrl($user));
        Mail::to($user->email)->queue(new PortalLinkMail('invitation', $user->name, $link, self::duration($hours * 60)));
        $this->audit->record('user.invitation_sent', 'user', $user->id, null, null, [], actor: ['type' => 'system', 'id' => null], organizationId: $user->organization_id);

        return ['link' => $link, 'expires_hours' => $hours];
    }

    /** La respuesta HTTP es genérica: nada de aquí revela si el correo existe. */
    public function requestPasswordReset(string $email): void
    {
        // Por organización (D-53): se busca el usuario DENTRO de la organización del host
        // (el scope global de organización lo filtra). Así el "olvidé mi contraseña" de un
        // correo que existe en varias organizaciones resuelve al usuario del inquilino por
        // cuyo dominio se pide, y el enlace apunta al destino correcto según el tipo.
        $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->whereIn('type', ['customer', 'staff'])->first();
        if ($user === null || ! $user->isActive()) {
            return;
        }
        if ($user->type === 'customer' && $user->password_hash === null) { // invitación sin activar: se reenvía la invitación
            $this->sendInvitation($user);

            return;
        }
        $audience = $user->type === 'staff' ? 'panel' : 'portal';
        $base = $audience === 'portal' ? $this->portalBaseUrl($user) : null;
        $token = $this->tokens->issue($user, UserTokenService::PASSWORD_RESET);
        Mail::to($user->email)->queue(new PortalLinkMail(
            'password_reset', $user->name, PortalLinkMail::link('password_reset', $token, $audience, $base),
            self::duration((int) config('hub.auth.password_reset_minutes')),
            $audience,
        ));
        $this->audit->record('user.password_reset_requested', 'user', $user->id, null, null, [], actor: ['type' => 'system', 'id' => null], organizationId: $user->organization_id);
    }

    /** @return array{name: string, email: string} correo enmascarado */
    public function verifyInvitation(string $token): array
    {
        [$user] = $this->tokens->check($token, UserTokenService::INVITATION);

        return ['name' => $user->name, 'email' => self::mask($user->email)];
    }

    public function acceptInvitation(string $token, string $password): void
    {
        $this->useToken($token, UserTokenService::INVITATION, $password, 'user.invitation_accepted', closeSessions: false, verifyEmail: true);
    }

    public function resetPassword(string $token, string $password): void
    {
        $this->useToken($token, UserTokenService::PASSWORD_RESET, $password, 'user.password_reset', closeSessions: true, verifyEmail: false);
    }

    private function useToken(string $token, string $purpose, string $password, string $action, bool $closeSessions, bool $verifyEmail): void
    {
        DB::transaction(function () use ($token, $purpose, $password, $action, $closeSessions, $verifyEmail): void {
            [$user, $tokenId] = $this->tokens->check($token, $purpose);
            if (! $this->tokens->consume($tokenId)) {
                throw new ProblemException(410, 'token_invalid');
            }
            $revoked = $this->passwords->set($user, $password, $closeSessions);
            if ($verifyEmail && $user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }
            // Cualquier otro enlace pendiente del usuario queda sin efecto.
            DB::table('user_tokens')->where('user_id', $user->id)->whereNull('consumed_at')->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
            $this->audit->record($action, 'user', $user->id, null, null, ['revoked_sessions' => $revoked],
                actor: ['type' => 'user', 'id' => $user->id], organizationId: $user->organization_id);
        });
    }

    /**
     * URL base del portal para los enlaces del correo de un cliente, SIEMPRE de SU
     * organización para que el enlace sea el del portal de ese inquilino y no cruce a
     * otro:
     *   1) dominio propio de portal verificado del inquilino (W6), si lo tiene; o
     *   2) su subdominio `<subdomain>.<base_domain>` conservando la ruta del portal
     *      (p. ej. `/portal`), si hay dominio base de inquilinos configurado; o
     *   3) null, para que el enlace caiga al host global de plataforma (`hub.portal.url`)
     *      —caso del operador y de inquilinos sin subdominio ni dominio propio—.
     * Nunca aplica a staff/panel.
     */
    private function portalBaseUrl(User $user): ?string
    {
        if ($user->organization_id === null) {
            return null;
        }
        $orgId = (string) $user->organization_id;

        $custom = TenantDomainHostResolver::activePortalHostForOrganization($orgId);
        if ($custom !== null) {
            return 'https://'.$custom;
        }

        $base = strtolower(trim((string) config('hub.tenancy.base_domain', '')));
        if ($base !== '') {
            $subdomain = DB::table('organizations')->where('id', $orgId)
                ->whereNull('deleted_at')->where('status', 'active')->value('subdomain');
            if (is_string($subdomain) && $subdomain !== '') {
                $path = (string) parse_url((string) config('hub.portal.url'), PHP_URL_PATH);

                return 'https://'.$subdomain.'.'.$base.$path;
            }
        }

        return null;
    }

    private static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $dot = strrpos($domain, '.');
        $host = $dot === false ? $domain : substr($domain, 0, $dot);
        $tld = $dot === false ? '' : substr($domain, $dot);

        return mb_substr($local, 0, 1).'***@'.mb_substr($host, 0, 1).'***'.$tld;
    }

    private static function duration(int $minutes): string
    {
        return $minutes % 60 === 0
            ? ($minutes / 60).($minutes === 60 ? ' hora' : ' horas')
            : $minutes.' minutos';
    }
}
