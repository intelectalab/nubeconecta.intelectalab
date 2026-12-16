<?php

declare(strict_types=1);

namespace Tests\Feature\Monitoring;

use App\Models\User;
use App\Modules\Monitoring\Models\Alert;
use App\Modules\Monitoring\Services\AlertService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

final class AlertTest extends IdentityTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
        app(CurrentOrganization::class)->set((string) $this->admin->organization_id);
    }

    private function raise(array $overrides = []): Alert
    {
        return app(AlertService::class)->raise(array_merge([
            'type' => 'capacity', 'severity' => 'high', 'title' => 'Nodo saturado', 'dedupe_key' => 'capacity:node:'.Str::uuid(),
        ], $overrides));
    }

    public function test_lists_filters_and_shows_alerts(): void
    {
        $this->raise(['type' => 'capacity', 'severity' => 'high']);
        $this->raise(['type' => 'budget', 'severity' => 'low', 'title' => 'Presupuesto excedido']);

        $this->getJson('/api/v1/admin/alerts')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/alerts?filter[type]=capacity')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'capacity');
        $this->getJson('/api/v1/admin/alerts?filter[severity]=low')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'budget');
    }

    public function test_raise_is_idempotent_by_dedupe_key(): void
    {
        $key = 'capacity:node:'.Str::uuid();
        $a = $this->raise(['dedupe_key' => $key]);
        $b = $this->raise(['dedupe_key' => $key, 'title' => 'Otro título']);
        $this->assertSame($a->id, $b->id); // misma alerta abierta, no se duplica
        $this->assertSame(1, Alert::query()->where('dedupe_key', $key)->count());
    }

    public function test_acknowledge_then_resolve_transitions(): void
    {
        $id = $this->raise()->id;
        $this->postJson("/api/v1/admin/alerts/{$id}/acknowledge", [])->assertOk()
            ->assertJsonPath('data.status', 'acknowledged')
            ->assertJsonPath('data.acknowledged_by', (string) $this->admin->id);
        $this->postJson("/api/v1/admin/alerts/{$id}/resolve", ['reason' => 'Se amplió el disco'])->assertOk()
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.detail.resolution', 'Se amplió el disco');
        $this->assertNotNull(Alert::query()->whereKey($id)->value('resolved_at'));
        // Ya resuelta: no se reconoce ni se resuelve de nuevo.
        $this->assertProblem($this->postJson("/api/v1/admin/alerts/{$id}/acknowledge", []), 422, 'validation_failed');
        $this->assertProblem($this->postJson("/api/v1/admin/alerts/{$id}/resolve", ['reason' => 'otra']), 422, 'validation_failed');
    }

    public function test_resolve_requires_reason(): void
    {
        $id = $this->raise()->id;
        $this->assertProblem($this->postJson("/api/v1/admin/alerts/{$id}/resolve", []), 422, 'validation_failed');
    }

    public function test_resolved_dedupe_key_can_be_raised_again(): void
    {
        $key = 'capacity:node:'.Str::uuid();
        $first = $this->raise(['dedupe_key' => $key]);
        app(AlertService::class)->resolve($first, (int) $first->version, 'resuelta');
        $second = $this->raise(['dedupe_key' => $key]);
        $this->assertNotSame($first->id, $second->id); // una nueva, porque la anterior ya no está abierta
    }

    public function test_alert_isolation_and_permission(): void
    {
        $foreignOrg = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $foreignOrg, 'name' => 'Otra org', 'slug' => 'otra-'.Str::lower(Str::random(8))]);
        $foreign = (string) Str::uuid(); $now = now();
        DB::table('alerts')->insert(['id' => $foreign, 'organization_id' => $foreignOrg, 'type' => 'capacity', 'severity' => 'high', 'title' => 'Ajena', 'detail' => '{}', 'dedupe_key' => 'x:'.Str::uuid(), 'status' => 'open', 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->getJson("/api/v1/admin/alerts/{$foreign}")->assertNotFound();

        $this->actingAs($this->makeUser(['sales'], mfa: true));
        $this->assertProblem($this->getJson('/api/v1/admin/alerts'), 403, 'forbidden');
    }
}
