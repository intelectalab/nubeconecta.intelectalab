<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Modules\Identity\Mail\MfaCodeMail;
use App\Modules\Identity\Models\UserSession;
use App\Modules\Identity\Services\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class AuthLoginTest extends IdentityTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    public function test_login_without_mfa_opens_session_and_me_lists_permissions(): void
    {
        $user = $this->makeUser(['support'], self::PASSWORD);

        $this->postJson('/api/v1/auth/login', ['email' => strtoupper($user->email), 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.mfa_required', false)
            ->assertJsonPath('data.user.email', $user->email);

        $me = $this->getJson('/api/v1/auth/me')->assertOk();
        $this->assertContains('helpdesk.ticket.view', $me->json('data.permissions'));
        // security.mfa.required_for_staff = true por defecto: debe enrolarse.
        $me->assertJsonPath('data.mfa.enrollment_required', true);

        $this->assertDatabaseHas('user_sessions', ['user_id' => $user->id, 'revoked_at' => null]);
        $this->assertDatabaseHas('audit_events', ['action' => 'user.logged_in', 'entity_id' => $user->id, 'actor_id' => $user->id]);
    }

    public function test_login_from_non_stateful_host_does_not_500_reading_session(): void
    {
        // Regresión: con los sitios de inquilino encendidos, el login puede llegar desde
        // un host que NO está en SANCTUM_STATEFUL_DOMAINS (la landing en el apex, un
        // subdominio de inquilino). Sanctum no activa la sesión → el request no tiene
        // store. mePayload leía $request->session() para el estado de impersonación y
        // lanzaba "Session store not set on request" (500 → "Ocurrió un error inesperado").
        $user = $this->makeUser(['support'], self::PASSWORD);

        $this->withHeaders(['Origin' => 'https://inquilino.ejemplo.test', 'Referer' => 'https://inquilino.ejemplo.test/'])
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.mfa_required', false)
            ->assertJsonPath('data.user.email', $user->email)
            // Sin sesión no hay vista de impersonación activa (se guarda, no revienta).
            ->assertJsonPath('data.user.tenant_impersonation', null)
            ->assertJsonPath('data.user.impersonation', null);
    }

    public function test_me_exposes_configurable_exchange_rate(): void
    {
        $user = $this->makeUser(['support'], self::PASSWORD);
        $this->actingAs($user);

        // El panel lee la tasa USD↔PEN del backend (no un 3.75 fijo en el código). Por
        // defecto, el valor de respaldo del ajuste tenancy.public.usd_pen_rate.
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.display.exchange_rate', 3.75);

        // Es configurable: al cambiar el ajuste de la org, me lo refleja.
        $this->setSetting('tenancy.public.usd_pen_rate', 3.9);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.display.exchange_rate', 3.9);
    }

    public function test_wrong_password_locks_account_after_max_attempts_with_same_response(): void
    {
        $user = $this->makeUser([], self::PASSWORD);

        for ($i = 1; $i <= 5; $i++) {
            $this->assertProblem($this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'mala-'.$i]), 422, 'validation_failed');
        }

        $user->refresh();
        $this->assertNotNull($user->locked_until);
        $this->assertTrue($user->locked_until->between(now()->addMinutes(14), now()->addMinutes(16)));

        // Con la contraseña correcta, la respuesta es idéntica a una credencial inválida.
        $locked = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->assertProblem($locked, 422, 'validation_failed');
        $locked->assertJsonPath('errors.email.0', __('problems.invalid_credentials'));

        $this->assertDatabaseHas('audit_events', ['action' => 'user.locked', 'entity_id' => $user->id]);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_disabled_or_unknown_user_cannot_login(): void
    {
        $user = $this->makeUser([], self::PASSWORD);
        $user->forceFill(['status' => 'disabled', 'disabled_at' => now()])->save();

        $this->assertProblem($this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD]), 422, 'validation_failed');
        $this->assertProblem($this->postJson('/api/v1/auth/login', ['email' => 'nadie@example.com', 'password' => self::PASSWORD]), 422, 'validation_failed');
    }

    public function test_login_with_totp_requires_second_step(): void
    {
        $user = $this->makeUser(['admin'], self::PASSWORD, mfa: true);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.mfa_required', true)
            ->assertJsonMissingPath('data.user');

        // Aún sin sesión.
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->assertProblem($this->postJson('/api/v1/auth/mfa/verify', ['method' => 'totp', 'code' => '000000']), 422, 'validation_failed');

        $code = Totp::code($user->mfa_secret);
        $this->postJson('/api/v1/auth/mfa/verify', ['method' => 'totp', 'code' => $code])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.mfa.enabled', true);

        $this->getJson('/api/v1/admin/users')->assertOk();
        $this->assertNotNull(UserSession::query()->where('user_id', $user->id)->value('mfa_verified_at'));

        // El mismo código no vale dos veces (step-up con código ya usado).
        $this->assertProblem($this->postJson('/api/v1/auth/mfa/step-up', ['code' => $code]), 422, 'validation_failed');
    }

    public function test_totp_enrollment_and_disable_with_recent_mfa(): void
    {
        $user = $this->makeUser(['support'], self::PASSWORD);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();

        // Sin MFA activa, la política lo exige: solo puede enrolarse.
        $this->assertProblem($this->getJson('/api/v1/admin/users'), 403, 'mfa_required');

        $secret = $this->postJson('/api/v1/auth/mfa/totp')->assertOk()->json('data.secret');
        $this->assertProblem($this->postJson('/api/v1/auth/mfa/totp/confirm', ['code' => '123456']), 422, 'validation_failed');

        $codes = $this->postJson('/api/v1/auth/mfa/totp/confirm', ['code' => Totp::code($secret)])
            ->assertCreated()
            ->json('data.recovery_codes');
        $this->assertCount(10, $codes);
        $this->assertTrue($user->refresh()->hasMfa());
        $this->assertSame(10, DB::table('mfa_recovery_codes')->where('user_id', $user->id)->count());
        $this->assertDatabaseHas('audit_events', ['action' => 'user.mfa_enabled', 'entity_id' => $user->id]);

        // Recién verificada, pero la política la exige: no puede quedarse sin segundo factor.
        $this->assertProblem($this->deleteJson('/api/v1/auth/mfa/totp'), 403, 'forbidden');

        // Sin la exigencia, sí puede desactivarla.
        $this->setSetting('security.mfa.required_for_staff', false);
        $this->deleteJson('/api/v1/auth/mfa/totp')->assertNoContent();
        $this->assertFalse($user->refresh()->hasMfa());
    }

    public function test_disable_totp_without_recent_mfa_is_rejected(): void
    {
        $user = $this->makeUser(['support'], self::PASSWORD, mfa: true);
        $this->actingAs($user); // sesión sin marca de MFA reciente

        $this->assertProblem($this->deleteJson('/api/v1/auth/mfa/totp'), 403, 'mfa_required');
    }

    public function test_changing_totp_app_requires_recent_mfa_step_up(): void
    {
        $user = $this->makeUser(['support'], self::PASSWORD, mfa: true);
        $this->actingAs($user); // sesión sin marca de MFA reciente
        // Cambiar/reconfigurar la app estando el 2FA activo exige confirmar el código actual (step-up reciente).
        $this->assertProblem($this->postJson('/api/v1/auth/mfa/totp'), 403, 'mfa_required');
    }

    public function test_recovery_code_is_single_use(): void
    {
        $user = $this->makeUser(['support'], self::PASSWORD);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $secret = $this->postJson('/api/v1/auth/mfa/totp')->json('data.secret');
        $recovery = $this->postJson('/api/v1/auth/mfa/totp/confirm', ['code' => Totp::code($secret)])->json('data.recovery_codes.0');
        $this->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertJsonPath('data.mfa_required', true);
        $this->postJson('/api/v1/auth/mfa/verify', ['method' => 'recovery', 'code' => $recovery])->assertOk();
        $this->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->assertProblem($this->postJson('/api/v1/auth/mfa/verify', ['method' => 'recovery', 'code' => $recovery]), 422, 'validation_failed');
    }

    public function test_login_offers_email_as_mfa_method_and_code_opens_session(): void
    {
        Mail::fake();
        $user = $this->makeUser(['admin'], self::PASSWORD, mfa: true);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.mfa_required', true)
            ->assertJsonPath('data.methods', ['totp', 'recovery', 'email']);

        $this->postJson('/api/v1/auth/mfa/email')->assertOk()->assertJsonPath('data.sent', true);

        $code = null;
        Mail::assertQueued(MfaCodeMail::class, function (MfaCodeMail $mail) use (&$code, $user): bool {
            $code = $mail->code;

            return $mail->hasTo($user->email);
        });
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $code);

        // Un código equivocado no abre sesión.
        $this->assertProblem($this->postJson('/api/v1/auth/mfa/verify', ['method' => 'email', 'code' => '000000']), 422, 'validation_failed');

        $this->postJson('/api/v1/auth/mfa/verify', ['method' => 'email', 'code' => $code])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);
        $this->getJson('/api/v1/admin/users')->assertOk();

        // De un solo uso: el mismo código ya no sirve para un step-up.
        $this->assertProblem($this->postJson('/api/v1/auth/mfa/step-up', ['method' => 'email', 'code' => $code]), 422, 'validation_failed');
    }

    public function test_email_mfa_resend_is_throttled_within_the_window(): void
    {
        Mail::fake();
        $user = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();

        $this->postJson('/api/v1/auth/mfa/email')->assertJsonPath('data.sent', true);
        // Un segundo envío inmediato no reenvía (ventana de reenvío vigente).
        $this->postJson('/api/v1/auth/mfa/email')->assertJsonPath('data.sent', false);

        Mail::assertQueued(MfaCodeMail::class, 1);
    }

    public function test_email_mfa_obeys_the_panel_settings(): void
    {
        Mail::fake();
        $user = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $login = fn () => $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();

        // Vigencia e intentos por código salen de los ajustes, no de la configuración fija.
        $this->setSetting('security.mfa.email_code_ttl_minutes', 3);
        $this->setSetting('security.mfa.email_code_max_attempts', 1);
        $login();
        $this->postJson('/api/v1/auth/mfa/email')->assertJsonPath('data.sent', true);
        $mail = Mail::queued(MfaCodeMail::class)->first();
        $this->assertSame(3, $mail->minutes);
        $wrong = $mail->code === '000000' ? '000001' : '000000';
        $this->postJson('/api/v1/auth/mfa/verify', ['method' => 'email', 'code' => $wrong])->assertStatus(422);
        $this->postJson('/api/v1/auth/mfa/verify', ['method' => 'email', 'code' => $mail->code])->assertStatus(422); // agotó los intentos

        // Apagado: ni se ofrece ni se envía.
        $this->setSetting('security.mfa.email_enabled', false);
        \Illuminate\Support\Facades\Cache::flush();
        $login()->assertJsonPath('data.methods', ['totp', 'recovery']);
        $this->postJson('/api/v1/auth/mfa/email')->assertJsonPath('data.sent', false);
    }

    public function test_logout_and_remote_revocation_end_the_session(): void
    {
        $user = $this->makeUser(['support'], self::PASSWORD);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $this->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->assertProblem($this->getJson('/api/v1/auth/me'), 401, 'unauthenticated');
        $this->assertNotNull(UserSession::query()->where('user_id', $user->id)->value('revoked_at'));

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        UserSession::query()->where('user_id', $user->id)->update(['revoked_at' => now()]);
        $this->assertProblem($this->getJson('/api/v1/auth/me'), 401, 'unauthenticated');
    }
}
