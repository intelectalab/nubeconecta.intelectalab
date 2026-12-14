<?php

declare(strict_types=1);

namespace Tests\Feature\Monitoring;

use App\Models\User;
use App\Modules\Monitoring\Jobs\RunMonitorChecks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** Sondeo automático de monitores: estados, vencimiento, omisiones, bitácora y aviso. */
final class MonitorProbeTest extends IdentityTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
    }

    private function monitor(array $over = []): string
    {
        $id = (string) Str::uuid();
        DB::table('monitors')->insert(array_merge([
            'id' => $id, 'organization_id' => $this->admin->organization_id, 'name' => 'Web '.Str::random(4),
            'type' => 'http', 'target' => 'https://sitio.test', 'interval_seconds' => 60,
            'status' => 'unknown', 'is_active' => true, 'last_checked_at' => null,
        ], $over));

        return $id;
    }

    private function run_job(): array
    {
        return app()->call([new RunMonitorChecks, 'handle']);
    }

    public function test_http_200_is_up_and_sets_last_checked(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $id = $this->monitor();

        $res = $this->run_job();

        $row = DB::table('monitors')->find($id);
        $this->assertSame('up', $row->status);
        $this->assertNotNull($row->last_checked_at);
        $this->assertSame(1, $row->version);
        $this->assertSame(['checked' => 1, 'changed' => 1, 'down' => 0], $res);
    }

    public function test_http_500_and_exception_are_down(): void
    {
        Http::fake(['https://roto.test*' => Http::response('x', 500), '*' => fn () => throw new \RuntimeException('timeout')]);
        $a = $this->monitor(['target' => 'roto.test']);
        $b = $this->monitor(['target' => 'https://lanza.test']);

        $res = $this->run_job();

        $this->assertSame('down', DB::table('monitors')->find($a)->status);
        $this->assertSame('down', DB::table('monitors')->find($b)->status);
        $this->assertSame(2, $res['down']);
    }

    public function test_only_due_monitors_are_probed(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $due = $this->monitor(['last_checked_at' => now()->subSeconds(120)]);
        $fresh = $this->monitor(['last_checked_at' => now()->subSeconds(10)]);

        $res = $this->run_job();

        $this->assertSame('up', DB::table('monitors')->find($due)->status);
        $this->assertSame('unknown', DB::table('monitors')->find($fresh)->status);
        $this->assertSame(1, $res['checked']);
    }

    public function test_inactive_and_heartbeat_monitors_are_untouched(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $off = $this->monitor(['is_active' => false]);
        $hb = $this->monitor(['type' => 'heartbeat', 'target' => 'agente-1']);

        $res = $this->run_job();

        $this->assertSame('unknown', DB::table('monitors')->find($off)->status);
        $this->assertSame('unknown', DB::table('monitors')->find($hb)->status);
        $this->assertNull(DB::table('monitors')->find($hb)->last_checked_at);
        $this->assertSame(0, $res['checked']);
    }

    public function test_transition_is_audited_and_notifies_authorizer(): void
    {
        Http::fake(['*' => Http::response('x', 503)]);
        $id = $this->monitor(['status' => 'up', 'name' => 'Mi Web', 'authorized_by' => $this->admin->id]);

        $res = $this->run_job();

        $this->assertSame(1, $res['changed']);
        $this->assertSame('down', DB::table('monitors')->find($id)->status);
        $this->assertTrue(DB::table('audit_events')->where('action', 'monitor.status_changed')->where('entity_id', $id)->exists());
        $this->assertTrue(DB::table('user_notifications')->where('user_id', $this->admin->id)->where('type', 'monitor.down')->where('body', 'Mi Web: caído')->exists());
    }

    public function test_same_status_does_not_audit(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $id = $this->monitor(['status' => 'up']);

        $res = $this->run_job();

        $this->assertSame(0, $res['changed']);
        $this->assertFalse(DB::table('audit_events')->where('action', 'monitor.status_changed')->where('entity_id', $id)->exists());
        $this->assertNotNull(DB::table('monitors')->find($id)->last_checked_at);
    }
}
