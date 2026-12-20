<?php

declare(strict_types=1);

namespace App\Modules\Automation\Http\Controllers;

use App\Modules\Automation\Domain\WebhookEventCatalog;
use App\Modules\Automation\Http\Resources\WebhookEndpointResource;
use App\Modules\Automation\Jobs\DeliverOutboundWebhook;
use App\Modules\Automation\Models\OutboundWebhookDelivery;
use App\Modules\Automation\Models\WebhookEndpoint;
use App\Modules\Automation\Services\OutboundWebhookDispatcher;
use App\Modules\Vault\Contracts\SigningSecretStore;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Webhooks salientes del inquilino (P-AUT-05, función api/outbound_webhooks). */
final class WebhookEndpointController
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SigningSecretStore $secrets,
        private readonly CurrentOrganization $organization,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['filter.is_active' => ['sometimes', 'boolean']]);

        $query = WebhookEndpoint::query()
            ->where('direction', 'outbound')
            ->when($request->has('filter.is_active'), fn ($q) => $q->where('is_active', $request->boolean('filter.is_active')))
            ->withCount([
                'deliveries as succeeded_count' => fn ($q) => $q->where('status', 'succeeded'),
                'deliveries as failed_count' => fn ($q) => $q->where('status', 'failed'),
                'deliveries as pending_count' => fn ($q) => $q->where('status', 'pending'),
            ])
            ->addSelect(['next_retry_at' => OutboundWebhookDelivery::query()
                ->selectRaw('min(next_retry_at)')
                ->whereColumn('webhook_endpoint_id', 'webhook_endpoints.id')
                ->where('status', 'failed'),
            ]);

        return CursorPagination::respond($query, $request, ['created_at'], WebhookEndpointResource::class, 'created_at');
    }

    public function show(string $id): JsonResponse
    {
        return (new WebhookEndpointResource($this->find($id)))->response();
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatePayload($request);

        $endpoint = DB::transaction(function () use ($data) {
            $endpoint = new WebhookEndpoint;
            $endpoint->fill([
                'direction' => 'outbound',
                'url' => $data['url'],
                'customer_id' => $data['customer_id'] ?? null,
                'events' => array_values(array_unique($data['events'])),
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ])->save();

            $secret = $this->secrets->createSigningSecret('webhook_endpoint', (string) $endpoint->id, 'Firma webhook '.Str::limit($endpoint->url, 40, ''));
            $endpoint->forceFill(['secret_id' => $secret['secret_id']])->save();
            $endpoint->setAttribute('plain_secret', $secret['plaintext']);

            return $endpoint;
        });

        $this->audit->record('webhook_endpoint.created', 'webhook_endpoint', (string) $endpoint->id, null, [
            'url' => $endpoint->url, 'events' => $endpoint->events, 'customer_id' => $endpoint->customer_id, 'is_active' => $endpoint->is_active,
        ]);
        OutboundWebhookDispatcher::forgetOrganizationCache($this->organization->id());

        return (new WebhookEndpointResource($endpoint))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $endpoint = $this->find($id);
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'url' => ['sometimes', 'url:http,https', 'max:2000'],
            'events' => ['sometimes', 'array', 'min:1'],
            'events.*' => [Rule::in(WebhookEventCatalog::EVENTS)],
            'customer_id' => ['sometimes', 'nullable', 'uuid', $this->customerRule()],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        VersionGuard::check($endpoint, $data['version']);

        $before = $endpoint->only(['url', 'events', 'customer_id', 'description', 'is_active']);
        $fields = array_intersect_key($data, array_flip(['url', 'events', 'customer_id', 'description', 'is_active']));
        if (isset($fields['events'])) {
            $fields['events'] = array_values(array_unique($fields['events']));
        }
        $endpoint->fill($fields)->save();

        $this->audit->record('webhook_endpoint.updated', 'webhook_endpoint', (string) $endpoint->id, $before, $endpoint->only(['url', 'events', 'customer_id', 'description', 'is_active']));
        OutboundWebhookDispatcher::forgetOrganizationCache($this->organization->id());

        return (new WebhookEndpointResource($endpoint->refresh()))->response();
    }

    public function destroy(string $id): JsonResponse
    {
        $endpoint = $this->find($id);
        $secretId = $endpoint->secret_id;

        DB::transaction(function () use ($endpoint) {
            OutboundWebhookDelivery::query()->where('webhook_endpoint_id', $endpoint->id)->delete();
            $endpoint->delete();
        });
        if ($secretId !== null) {
            $this->secrets->deleteSigningSecret($secretId);
        }

        $this->audit->record('webhook_endpoint.deleted', 'webhook_endpoint', $id, ['url' => $endpoint->url, 'events' => $endpoint->events], ['deleted' => true]);
        OutboundWebhookDispatcher::forgetOrganizationCache($this->organization->id());

        return response()->json(null, 204);
    }

    public function rotateSecret(string $id): JsonResponse
    {
        $endpoint = $this->find($id);
        if ($endpoint->secret_id === null) {
            throw ProblemException::badRequest('Este endpoint no tiene secreto de firma.');
        }
        $plain = $this->secrets->rotateSigningSecret($endpoint->secret_id);
        $endpoint->setAttribute('plain_secret', $plain);

        $this->audit->record('webhook_endpoint.secret_rotated', 'webhook_endpoint', (string) $endpoint->id, null, ['rotated' => true]);

        return (new WebhookEndpointResource($endpoint))->response();
    }

    public function test(string $id): JsonResponse
    {
        $endpoint = $this->find($id);
        if (! $endpoint->is_active) {
            throw ProblemException::badRequest('Activa el endpoint antes de probarlo.');
        }
        $eventId = (string) Str::uuid();
        DeliverOutboundWebhook::dispatch((string) $endpoint->id, $this->organization->id(), $eventId, 'webhook.test', [
            'id' => $eventId, 'type' => 'webhook.test', 'occurred_at' => now()->toIso8601String(),
            'organization_id' => $this->organization->id(), 'entity' => ['type' => null, 'id' => null],
            'customer_id' => null, 'data' => ['message' => 'Prueba de webhook de NubeConecta.'],
        ]);

        $this->audit->record('webhook_endpoint.tested', 'webhook_endpoint', (string) $endpoint->id, null, ['event_id' => $eventId]);

        return response()->json(['data' => ['queued' => true, 'event_id' => $eventId]], 202);
    }

    /** @return array<string, mixed> */
    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'url' => ['required', 'url:http,https', 'max:2000'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(WebhookEventCatalog::EVENTS)],
            'customer_id' => ['sometimes', 'nullable', 'uuid', $this->customerRule()],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    private function customerRule(): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists('customers', 'id')->where(fn ($q) => $q->where('organization_id', $this->organization->id())->whereNull('deleted_at'));
    }

    private function find(string $id): WebhookEndpoint
    {
        $endpoint = WebhookEndpoint::query()->where('direction', 'outbound')->whereKey($id)->first();

        return $endpoint ?? throw ProblemException::notFound();
    }
}
