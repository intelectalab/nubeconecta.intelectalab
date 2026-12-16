<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\User;
use App\Modules\Inventory\Jobs\CheckCapacityThresholds;
use App\Modules\Monitoring\Models\Alert;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

final class CheckCapacityThresholdsTest extends IdentityTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
    }

    /** @param array<string, mixed> $attrs */
    private function node(array $attrs): string
    {
        $resource = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => 'Node '.uniqid()])->assertCreated()->json('data.id');

        return $this->postJson('/api/v1/admin/hosting-nodes', array_merge(['resource_id' => $resource, 'kind' => 'reseller', 'hostname' => uniqid('n').'.example.test'], $attrs))->assertCreated()->json('data.id');
    }

    /** @return array{raised: int, escalated: int, resolved: int} */
    private function runJob(): array
    {
        return app()->call([new CheckCapacityThresholds, 'handle']);
    }

    private function alertOf(string $node): ?Alert
    {
        return Alert::query()->where('dedupe_key', "capacity:node:{$node}")->first();
    }

    public function test_raises_capacity_alert_and_task_over_threshold(): void
    {
        $node = $this->node(['disk_quota_mb' => 1000, 'disk_used_mb' => 880]); // 88% -> banda 85 -> high
        $counts = $this->runJob();

        $this->assertSame(1, $counts['raised']);
        $alert = $this->alertOf($node);
        $this->assertNotNull($alert);
        $this->assertSame('capacity', $alert->type);
        $this->assertSame('high', $alert->severity);
        $this->assertSame($node, $alert->source_id);
        $this->assertEquals(88, $alert->detail['usage_percent']);
        $this->assertNotNull($alert->task_id);
        $task = DB::table('tasks')->where('id', $alert->task_id)->first();
        $this->assertSame('alert', $task->source_type);
        $this->assertSame($alert->id, $task->source_id);
    }

    public function test_rerun_is_idempotent(): void
    {
        $node = $this->node(['disk_quota_mb' => 1000, 'disk_used_mb' => 880]);
        $this->runJob();
        $second = $this->runJob();

        $this->assertSame(0, $second['raised']);
        $this->assertSame(1, Alert::query()->where('dedupe_key', "capacity:node:{$node}")->count());
    }

    public function test_escalates_severity_when_usage_rises(): void
    {
        $node = $this->node(['disk_quota_mb' => 1000, 'disk_used_mb' => 880]); // high
        $this->runJob();
        DB::table('hosting_nodes')->where('id', $node)->update(['disk_used_mb' => 970]); // 97% -> crítico
        $counts = $this->runJob();

        $this->assertSame(1, $counts['escalated']);
        $this->assertSame('critical', $this->alertOf($node)->severity);
        $this->assertSame(1, Alert::query()->where('dedupe_key', "capacity:node:{$node}")->count()); // sigue siendo una
    }

    public function test_auto_resolves_on_recovery(): void
    {
        $node = $this->node(['disk_quota_mb' => 1000, 'disk_used_mb' => 880]);
        $this->runJob();
        DB::table('hosting_nodes')->where('id', $node)->update(['disk_used_mb' => 500]); // 50% -> por debajo del primer umbral
        $counts = $this->runJob();

        $this->assertSame(1, $counts['resolved']);
        $this->assertSame('resolved', $this->alertOf($node)->status);
    }

    public function test_task_creation_is_configurable(): void
    {
        $this->setSetting('inventory.capacity_alert_creates_task', false);
        $node = $this->node(['disk_quota_mb' => 1000, 'disk_used_mb' => 880]);
        $this->runJob();

        $this->assertNull($this->alertOf($node)->task_id);
    }
}
