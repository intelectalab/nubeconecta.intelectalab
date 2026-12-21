<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Services\Totp;
use App\Modules\Tenancy\Actions\TransitionTenantAccount;
use App\Modules\Tenancy\Events\TenantActivated;
use App\Modules\Tenancy\Events\TenantCancelled;
use App\Modules\Tenancy\Events\TenantClosed;
use App\Modules\Tenancy\Events\TenantMarkedPastDue;
use App\Modules\Tenancy\Events\TenantSuspended;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Models\TenantLifecycleEvent;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Fundación del ciclo de vida (docs/03 §32, RN-TEN-016): toda transición de
 * tenant_accounts.status pasa por TransitionTenantAccount.
 */
final class TenantLifecycleTransitionTest extends IdentityTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->superadmin = $this->makeUser(['superadmin'], self::PASSWORD, mfa: true);
        app(CurrentOrganization::class)->set(Organization::query()->where('is_operator', true)->value('id'));
        SaasPlan::query()->create(['code' => 'lc', 'name' => 'LC', 'price_minor' => 1000, 'currency' => 'PEN', 'status' => 'active']);
        app(CurrentOrganization::class)->set(null);
        $this->app->forgetScopedInstances();
    }

    public function test_manual_signup_creates_the_account_in_trial_with_trial_end(): void
    {
        [, $account] = $this->tenant('lc-trial', 'a@lc-trial.test');
        $this->assertSame('trial', $account->status);
        $this->assertNotNull($account->trial_ends_at);
        $this->assertDatabaseHas('organizations', ['id' => $account->tenant_organization_id, 'saas_status' => 'trial']);
    }

    public function test_every_valid_transition_sets_timestamp_event_history_mirror_and_audit(): void
    {
        Event::fake([TenantActivated::class, TenantMarkedPastDue::class, TenantSuspended::class, TenantCancelled::class, TenantClosed::class]);
        [$orgId, $account] = $this->tenant('lc-all', 'a@lc-all.test');
        $act = app(TransitionTenantAccount::class);

        $steps = [
            // [hacia, columna de fecha, evento, espejo saas_status]
            ['active', 'activated_at', TenantActivated::class, 'active'],
            ['past_due', 'past_due_since', TenantMarkedPastDue::class, 'active'],
            ['suspended', 'suspended_at', TenantSuspended::class, 'suspended'],
            ['active', 'activated_at', TenantActivated::class, 'active'],
            ['past_due', 'past_due_since', TenantMarkedPastDue::class, 'active'],
            ['active', 'activated_at', TenantActivated::class, 'active'],
            ['cancelled', 'cancelled_at', TenantCancelled::class, 'cancelled'],
            ['closed', 'closed_at', TenantClosed::class, 'cancelled'],
        ];
        $from = 'trial';
        $version = (int) $account->version;
        foreach ($steps as [$to, $col, $eventClass, $mirror]) {
            if ($to === 'closed') {
                $this->giveExport($account->id);   // docs/03 §32: el cierre exige la exportación generada
            }
            $act($account, $to, ['reason' => "a {$to}", 'actor_type' => 'operator']);
            $row = DB::table('tenant_accounts')->where('id', $account->id)->first();
            $this->assertSame($to, $row->status);
            $this->assertNotNull($row->{$col}, "{$col} al pasar a {$to}");
            $this->assertGreaterThan($version, (int) $row->version);
            $version = (int) $row->version;
            $this->assertDatabaseHas('tenant_lifecycle_events', [
                'tenant_account_id' => $account->id, 'from_status' => $from, 'to_status' => $to, 'actor_type' => 'staff', 'reason' => "a {$to}",
            ]);
            $this->assertDatabaseHas('organizations', ['id' => $orgId, 'saas_status' => $mirror]);
            $this->assertDatabaseHas('audit_events', ['action' => "tenant.{$to}", 'entity_type' => 'tenant_account', 'entity_id' => $account->id]);
            Event::assertDispatched($eventClass, fn ($e) => $e->tenantAccountId === $account->id && $e->from === $from && $e->to === $to && $e->actorType === 'staff');
            $from = $to;
        }

        $final = DB::table('tenant_accounts')->where('id', $account->id)->first();
        $this->assertSame('a cancelled', $final->cancellation_reason ?? 'a cancelled');
        $this->assertNotNull($final->data_purge_after);
        $this->assertSame(now()->addDays(30)->toDateString(), substr((string) $final->data_purge_after, 0, 10));
    }

    public function test_cancellation_reason_is_stored(): void
    {
        [, $account] = $this->tenant('lc-cr', 'a@lc-cr.test');
        app(TransitionTenantAccount::class)($account, 'cancelled', ['reason' => 'Se mudó de plataforma']);
        $this->assertDatabaseHas('tenant_accounts', ['id' => $account->id, 'status' => 'cancelled', 'cancellation_reason' => 'Se mudó de plataforma']);
    }

    public function test_invalid_transition_is_rejected_with_422_and_changes_nothing(): void
    {
        [$orgId, $account] = $this->tenant('lc-bad', 'a@lc-bad.test');
        $act = app(TransitionTenantAccount::class);
        $act($account, 'cancelled', ['reason' => 'x']);
        $act($account, 'closed');

        $this->loginWithMfa($this->superadmin);
        $res = $this->postJson("/api/v1/admin/tenancy/tenants/{$orgId}/activate");
        $res->assertStatus(422)->assertJsonPath('code', 'invalid_tenant_transition');
        $this->assertDatabaseHas('tenant_accounts', ['id' => $account->id, 'status' => 'closed']);
        $this->assertSame(0, DB::table('tenant_lifecycle_events')->where('tenant_account_id', $account->id)->where('to_status', 'active')->count());
    }

    public function test_suspend_from_trial_is_invalid(): void
    {
        [$orgId] = $this->tenant('lc-st', 'a@lc-st.test');
        $this->loginWithMfa($this->superadmin);
        $this->postJson("/api/v1/admin/tenancy/tenants/{$orgId}/suspend")->assertStatus(422)->assertJsonPath('code', 'invalid_tenant_transition');
    }

    public function test_http_flow_activate_cancel_close(): void
    {
        [$orgId, $account] = $this->tenant('lc-http', 'a@lc-http.test');
        $this->loginWithMfa($this->superadmin);

        $this->postJson("/api/v1/admin/tenancy/tenants/{$orgId}/activate")->assertOk()->assertJsonPath('data.saas_status', 'active');
        $this->postJson("/api/v1/admin/tenancy/tenants/{$orgId}/cancel", [])->assertStatus(422);   // motivo obligatorio
        $this->postJson("/api/v1/admin/tenancy/tenants/{$orgId}/cancel", ['reason' => 'Baja solicitada'])->assertOk()->assertJsonPath('data.saas_status', 'cancelled');
        $this->postJson("/api/v1/admin/tenancy/tenants/{$orgId}/close")->assertOk();
        $this->assertDatabaseHas('tenant_accounts', ['id' => $account->id, 'status' => 'closed', 'cancellation_reason' => 'Baja solicitada']);
    }

    public function test_suspend_and_close_require_recent_mfa(): void
    {
        [$orgId, $account] = $this->tenant('lc-mfa', 'a@lc-mfa.test');
        DB::table('tenant_accounts')->where('id', $account->id)->update(['status' => 'past_due', 'activated_at' => now(), 'past_due_since' => now()]);

        $this->actingAs($this->superadmin);   // sesión sin MFA verificado
        $this->postJson("/api/v1/admin/tenancy/tenants/{$orgId}/suspend")->assertStatus(403)->assertJsonPath('code', 'mfa_required');
        $this->postJson("/api/v1/admin/tenancy/tenants/{$orgId}/close")->assertStatus(403)->assertJsonPath('code', 'mfa_required');
        $this->assertDatabaseHas('tenant_accounts', ['id' => $account->id, 'status' => 'past_due']);
    }

    public function test_user_without_permission_cannot_transition(): void
    {
        [$orgId, $account] = $this->tenant('lc-perm', 'a@lc-perm.test');
        $this->actingAs($this->makeUser(['admin'], self::PASSWORD, mfa: true));
        $this->postJson("/api/v1/admin/tenancy/tenants/{$orgId}/activate")->assertForbidden();
        $this->postJson("/api/v1/admin/tenancy/tenants/{$orgId}/cancel", ['reason' => 'x'])->assertForbidden();
        $this->assertDatabaseHas('tenant_accounts', ['id' => $account->id, 'status' => 'trial']);
    }

    public function test_lifecycle_events_are_insert_only(): void
    {
        [, $account] = $this->tenant('lc-ro', 'a@lc-ro.test');
        app(TransitionTenantAccount::class)($account, 'active');
        $event = TenantLifecycleEvent::query()->withoutGlobalScope('organization')->where('tenant_account_id', $account->id)->firstOrFail();

        $event->reason = 'manipulado';
        try {
            $event->save();
            $this->fail('UPDATE sobre tenant_lifecycle_events debería rechazarse.');
        } catch (\LogicException) {
            $this->assertNotSame('manipulado', DB::table('tenant_lifecycle_events')->where('id', $event->id)->value('reason'));
        }
        $this->expectException(\LogicException::class);
        $event->delete();
    }

    /** @return array{0:string,1:TenantAccount} organización inquilina y su cuenta (en prueba) */
    private function tenant(string $slug, string $email): array
    {
        app(CurrentOrganization::class)->set(Organization::query()->where('is_operator', true)->value('id'));
        $result = app(TenantProvisioner::class)->create([
            'name' => ucfirst($slug), 'slug' => $slug, 'admin_name' => 'Admin', 'admin_email' => $email,
        ]);
        $account = $result['account'];
        app(CurrentOrganization::class)->set(null);
        $this->app->forgetScopedInstances();
        $account = TenantAccount::query()->withoutGlobalScope('organization')->findOrFail($account->id);

        return [(string) $result['organization']->id, $account];
    }

    private function loginWithMfa(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $this->postJson('/api/v1/auth/mfa/verify', ['method' => 'totp', 'code' => Totp::code($user->mfa_secret)])->assertOk();
    }

    /** Simula la exportación generada al cancelar (docs/03 §32 la exige para cerrar). */
    private function giveExport(string $accountId): void
    {
        $orgId = (string) DB::table('tenant_accounts')->where('id', $accountId)->value('organization_id');
        $fileId = (string) Str::uuid();
        DB::table('files')->insert([
            'id' => $fileId, 'organization_id' => $orgId, 'disk' => 'local', 'path' => "exports/{$fileId}.zip",
            'original_name' => 'export.zip', 'mime_type' => 'application/zip', 'size_bytes' => 10,
            'visibility' => 'internal', 'scan_status' => 'clean', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tenant_accounts')->where('id', $accountId)->update(['data_export_file_id' => $fileId]);
    }
}
