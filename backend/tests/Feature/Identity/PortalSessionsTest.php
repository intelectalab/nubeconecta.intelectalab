<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Modules\Identity\Models\UserSession;

final class PortalSessionsTest extends IdentityTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    private function other(object $user, array $attrs = []): UserSession
    {
        return UserSession::query()->forceCreate(array_merge([
            'user_id' => $user->id, 'organization_id' => $user->organization_id,
            'session_token_hash' => hash('sha256', uniqid('', true)), 'ip' => '203.0.113.9',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36',
            'last_activity_at' => now()->subMinutes(5), 'expires_at' => now()->addHours(5),
        ], $attrs));
    }

    private function login(): \App\Models\User
    {
        $user = $this->makeUser(['customer_user'], self::PASSWORD, type: 'customer');
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();

        return $user;
    }

    public function test_lists_only_own_active_sessions_and_flags_current(): void
    {
        $user = $this->login();
        $mine = $this->other($user);
        $this->other($user, ['revoked_at' => now()]);
        $this->other($user, ['expires_at' => now()->subHour()]);
        $stranger = $this->makeUser(['customer_user'], type: 'customer');
        $foreign = $this->other($stranger);

        $res = $this->getJson('/api/v1/portal/sessions')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $ids = collect($res->json('data'))->pluck('id');
        $this->assertCount(2, $ids);
        $this->assertTrue($ids->contains($mine->id));
        $this->assertFalse($ids->contains($foreign->id));
        $this->assertCount(1, collect($res->json('data'))->where('is_current', true));
        $this->assertStringNotContainsString('session_token_hash', $res->getContent());
        $this->assertSame('Chrome en Windows', collect($res->json('data'))->firstWhere('id', $mine->id)['device']);
    }

    public function test_cannot_revoke_someone_elses_session(): void
    {
        $this->login();
        $foreign = $this->other($this->makeUser(['customer_user'], type: 'customer'));

        $this->deleteJson("/api/v1/portal/sessions/{$foreign->id}")->assertNotFound();
        $this->assertNull($foreign->fresh()->revoked_at);
    }

    public function test_cannot_revoke_current_session(): void
    {
        $user = $this->login();
        $current = UserSession::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertProblem($this->deleteJson("/api/v1/portal/sessions/{$current->id}"), 400, 'cannot_revoke_current');
        $this->assertNull($current->fresh()->revoked_at);
    }

    public function test_revokes_own_other_session_and_audits(): void
    {
        $user = $this->login();
        $mine = $this->other($user);

        $this->deleteJson("/api/v1/portal/sessions/{$mine->id}")->assertNoContent();
        $this->assertNotNull($mine->fresh()->revoked_at);
        $this->assertDatabaseHas('audit_events', ['action' => 'identity.session.revoked', 'entity_id' => $mine->id]);
        $this->assertCount(1, $this->getJson('/api/v1/portal/sessions')->json('data'));
    }
}
