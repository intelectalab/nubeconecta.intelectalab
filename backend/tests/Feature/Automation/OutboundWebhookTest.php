<?php

declare(strict_types=1);

namespace Tests\Feature\Automation;

use App\Models\User;
use App\Modules\Automation\Jobs\DeliverOutboundWebhook;
use App\Modules\Automation\Models\OutboundWebhookDelivery;
use App\Modules\Automation\Models\WebhookEndpoint;
use App\Modules\Identity\Models\Organization;
use App\Modules\Vault\Contracts\SigningSecretStore;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\OutboundUrlGuard;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Webhooks salientes (AUT, P-AUT-05, función outbound_webhooks): CRUD, secreto de
 * firma en la bóveda revelado una sola vez, aislamiento por organización, reenvío de
 * eventos auditados, firma HMAC y reintentos con espera creciente.
 */
final class OutboundWebhookTest extends IdentityTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // La entrega valida el destino contra OutboundUrlGuard (SSRF). En pruebas no hay
        // DNS real: se inyecta un guard con resolutor fijo a una IP pública para no depender
        // de la red (mismo recurso que usa WebConnectorTest). La prueba de bloqueo SSRF
        // reemplaza esto por el guard real con una IP privada.
        $this->app->instance(OutboundUrlGuard::class, new OutboundUrlGuard(fn (): array => ['93.184.216.34']));
    }

    public function test_delivery_blocks_ssrf_to_private_target(): void
    {
        $admin = $this->makeUser(['superadmin'], mfa: true);
        $this->actAs($admin);
        // Guard real (sin stub) y destino interno: debe bloquearse sin salir a la red.
        $this->app->instance(OutboundUrlGuard::class, new OutboundUrlGuard);
        config(['hub.outbound.allow_private_targets' => false]);

        $endpoint = WebhookEndpoint::query()->create([
            'direction' => 'outbound', 'url' => 'http://127.0.0.1:9000/internal', 'events' => ['order.created'], 'is_active' => true,
        ]);
        $eventId = (string) Str::uuid();

        Http::fake();
        $this->runDelivery($endpoint->id, $admin->organization_id, $eventId, ['id' => $eventId, 'type' => 'order.created'], 1);

        Http::assertNothingSent();
        $row = OutboundWebhookDelivery::query()->where('event_id', $eventId)->firstOrFail();
        $this->assertSame('failed', $row->status);
        $this->assertStringContainsString('privada', (string) $row->response_excerpt);
    }

    private function actAs(User $user): void
    {
        $this->app['auth']->forgetGuards();
        app(CurrentOrganization::class)->set((string) $user->organization_id);
        $this->actingAs($user);
    }

    public function test_requires_permission(): void
    {
        $this->setSetting('security.mfa.required_for_staff', false);
        $this->actAs($this->makeUser(['support']));

        $this->assertProblem($this->getJson('/api/v1/admin/webhook-endpoints'), 403, 'forbidden');
    }

    public function test_create_reveals_secret_once_lists_without_it_and_isolates(): void
    {
        $admin = $this->makeUser(['superadmin'], mfa: true);
        $this->actAs($admin);

        $created = $this->postJson('/api/v1/admin/webhook-endpoints', [
            'url' => 'https://integrador.example.com/hooks', 'events' => ['order.created', 'invoice.issued'],
        ])->assertCreated()
            ->assertJsonPath('data.has_secret', true)
            ->assertJsonPath('data.events', ['order.created', 'invoice.issued']);
        $this->assertNotEmpty($created->json('data.plain_secret'));
        $id = $created->json('data.id');

        $list = $this->getJson('/api/v1/admin/webhook-endpoints')->assertOk()->assertJsonCount(1, 'data');
        $this->assertArrayNotHasKey('plain_secret', $list->json('data.0'));
        $this->assertSame(0, $list->json('data.0.deliveries.succeeded'));

        $this->getJson("/api/v1/admin/webhook-endpoints/{$id}")->assertOk()->assertJsonMissingPath('data.plain_secret');
        $this->assertSame(1, DB::table('audit_events')->where('entity_type', 'webhook_endpoint')->where('action', 'webhook_endpoint.created')->count());

        // Un endpoint de OTRA organización no se ve ni se puede abrir.
        $orgB = Organization::query()->create(['name' => 'Inquilino B', 'slug' => 'inq-b-wh', 'country' => 'PE']);
        $otherId = app(CurrentOrganization::class)->runAs($orgB->id, fn () => WebhookEndpoint::query()->create([
            'direction' => 'outbound', 'url' => 'https://ajeno.example.com', 'events' => ['order.created'],
        ])->id);
        $this->actAs($admin);
        $this->getJson('/api/v1/admin/webhook-endpoints')->assertOk()->assertJsonCount(1, 'data');
        $this->assertProblem($this->getJson("/api/v1/admin/webhook-endpoints/{$otherId}"), 404, 'not_found');
    }

    public function test_rejects_unknown_event(): void
    {
        $this->actAs($this->makeUser(['superadmin'], mfa: true));

        $this->assertProblem($this->postJson('/api/v1/admin/webhook-endpoints', [
            'url' => 'https://x.example.com', 'events' => ['nope.invented'],
        ]), 422, 'validation_failed');
    }

    public function test_rotate_secret_reveals_a_new_value_once(): void
    {
        $admin = $this->makeUser(['superadmin'], mfa: true);
        $this->actAs($admin);
        $id = $this->postJson('/api/v1/admin/webhook-endpoints', [
            'url' => 'https://x.example.com', 'events' => ['order.created'],
        ])->json('data.id');

        $rotated = $this->postJson("/api/v1/admin/webhook-endpoints/{$id}/rotate-secret")->assertOk();
        $this->assertNotEmpty($rotated->json('data.plain_secret'));
        $this->assertSame(1, DB::table('audit_events')->where('action', 'webhook_endpoint.secret_rotated')->count());
    }

    public function test_audited_event_enqueues_delivery_only_to_subscribed_active_endpoints(): void
    {
        $admin = $this->makeUser(['superadmin'], mfa: true);
        $this->actAs($admin);
        $this->postJson('/api/v1/admin/webhook-endpoints', [
            'url' => 'https://x.example.com', 'events' => ['customer.created'],
        ])->assertCreated();

        Queue::fake();
        // Un evento suscrito encola; uno no suscrito no; uno fuera del catálogo tampoco.
        app(AuditLogger::class)->record('customer.created', 'customer', (string) Str::uuid(), null, ['name' => 'Ana']);
        app(AuditLogger::class)->record('order.created', 'order', (string) Str::uuid(), null, []);
        app(AuditLogger::class)->record('service.suspended', 'service', (string) Str::uuid(), null, []);

        Queue::assertPushed(DeliverOutboundWebhook::class, 1);
        Queue::assertPushed(DeliverOutboundWebhook::class, fn (DeliverOutboundWebhook $j) => $j->eventType === 'customer.created');
    }

    public function test_delivery_signs_body_and_records_success(): void
    {
        $admin = $this->makeUser(['superadmin'], mfa: true);
        $this->actAs($admin);
        $created = $this->postJson('/api/v1/admin/webhook-endpoints', [
            'url' => 'https://ok.example.com/hook', 'events' => ['order.created'],
        ])->json('data');
        $endpoint = WebhookEndpoint::query()->findOrFail($created['id']);
        $secret = app(SigningSecretStore::class)->revealSigningSecret($endpoint->secret_id);
        $eventId = (string) Str::uuid();
        $envelope = ['id' => $eventId, 'type' => 'order.created', 'data' => ['total' => 100]];

        Http::fake(['*' => Http::response('gracias', 200)]);
        $this->runDelivery($endpoint->id, $admin->organization_id, $eventId, $envelope, 1);

        $body = json_encode($envelope, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $expected = 'sha256='.hash_hmac('sha256', $body, $secret);
        Http::assertSent(fn ($req) => $req->url() === 'https://ok.example.com/hook'
            && $req->header('X-Hub-Signature-256')[0] === $expected
            && $req->header('X-Hub-Event')[0] === 'order.created');
        $this->assertSame('succeeded', OutboundWebhookDelivery::query()->where('event_id', $eventId)->value('status'));
    }

    public function test_delivery_failure_marks_failed_and_schedules_retry(): void
    {
        $admin = $this->makeUser(['superadmin'], mfa: true);
        $this->actAs($admin);
        $endpointId = $this->postJson('/api/v1/admin/webhook-endpoints', [
            'url' => 'https://ok.example.com/hook', 'events' => ['order.created'],
        ])->json('data.id');
        $failId = (string) Str::uuid();

        Http::fake(['*' => Http::response('boom', 500)]);
        Queue::fake();
        $this->runDelivery($endpointId, $admin->organization_id, $failId, ['id' => $failId, 'type' => 'order.created'], 1);

        $row = OutboundWebhookDelivery::query()->where('event_id', $failId)->firstOrFail();
        $this->assertSame('failed', $row->status);
        $this->assertNotNull($row->next_retry_at);
        Queue::assertPushed(DeliverOutboundWebhook::class, fn (DeliverOutboundWebhook $j) => $j->eventId === $failId && $j->attempt === 2);
    }

    public function test_retry_endpoint_queues_a_new_attempt(): void
    {
        $admin = $this->makeUser(['superadmin'], mfa: true);
        $this->actAs($admin);
        $endpointId = $this->postJson('/api/v1/admin/webhook-endpoints', [
            'url' => 'https://x.example.com', 'events' => ['order.created'],
        ])->json('data.id');
        $eventId = (string) Str::uuid();
        $delivery = OutboundWebhookDelivery::query()->create([
            'webhook_endpoint_id' => $endpointId, 'event_id' => $eventId, 'event_type' => 'order.created',
            'payload' => ['id' => $eventId], 'attempt' => 1, 'status' => 'failed',
        ]);

        Queue::fake();
        $this->postJson("/api/v1/admin/outbound-webhook-deliveries/{$delivery->id}/retry")->assertStatus(202)->assertJsonPath('data.attempt', 2);
        Queue::assertPushed(DeliverOutboundWebhook::class, fn (DeliverOutboundWebhook $j) => $j->eventId === $eventId && $j->attempt === 2);
    }

    /** @param array<string, mixed> $envelope */
    private function runDelivery(string $endpointId, string $orgId, string $eventId, array $envelope, int $attempt): void
    {
        (new DeliverOutboundWebhook($endpointId, $orgId, $eventId, (string) ($envelope['type'] ?? 'order.created'), $envelope, $attempt))
            ->handle(app(SigningSecretStore::class), app(CurrentOrganization::class), app(SettingsReader::class));
    }
}
