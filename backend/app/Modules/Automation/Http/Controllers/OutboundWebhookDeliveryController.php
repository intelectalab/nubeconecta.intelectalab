<?php

declare(strict_types=1);

namespace App\Modules\Automation\Http\Controllers;

use App\Modules\Automation\Http\Resources\OutboundWebhookDeliveryResource;
use App\Modules\Automation\Jobs\DeliverOutboundWebhook;
use App\Modules\Automation\Models\OutboundWebhookDelivery;
use App\Modules\Automation\Models\WebhookEndpoint;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Bitácora de entregas de webhooks salientes (P-AUT-05): listar, ver y reenviar. */
final class OutboundWebhookDeliveryController
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CurrentOrganization $organization,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.webhook_endpoint_id' => ['sometimes', 'uuid'],
            'filter.status' => ['sometimes', Rule::in(OutboundWebhookDelivery::STATUSES)],
        ]);

        $query = OutboundWebhookDelivery::query()
            ->when($request->input('filter.webhook_endpoint_id'), fn ($q, $e) => $q->where('webhook_endpoint_id', $e))
            ->when($request->input('filter.status'), fn ($q, $s) => $q->where('status', $s));

        return CursorPagination::respond($query, $request, ['created_at', 'status'], OutboundWebhookDeliveryResource::class, 'created_at');
    }

    public function show(string $id): JsonResponse
    {
        return (new OutboundWebhookDeliveryResource($this->find($id)))->response();
    }

    public function retry(string $id): JsonResponse
    {
        $delivery = $this->find($id);
        $endpoint = WebhookEndpoint::query()->whereKey($delivery->webhook_endpoint_id)->first();
        if ($endpoint === null || ! $endpoint->is_active) {
            throw ProblemException::badRequest('El endpoint no existe o está inactivo.');
        }

        // Nuevo intento: evita colisión con el UNIQUE (endpoint, event, attempt).
        $nextAttempt = (int) OutboundWebhookDelivery::query()
            ->where('webhook_endpoint_id', $delivery->webhook_endpoint_id)
            ->where('event_id', $delivery->event_id)
            ->max('attempt') + 1;

        DeliverOutboundWebhook::dispatch(
            (string) $endpoint->id, $this->organization->id(), $delivery->event_id, $delivery->event_type, (array) $delivery->payload, $nextAttempt,
        );

        $this->audit->record('outbound_webhook_delivery.retried', 'outbound_webhook_delivery', (string) $delivery->id, null, ['attempt' => $nextAttempt]);

        return response()->json(['data' => ['queued' => true, 'attempt' => $nextAttempt]], 202);
    }

    private function find(string $id): OutboundWebhookDelivery
    {
        $delivery = OutboundWebhookDelivery::query()->whereKey($id)->first();

        return $delivery ?? throw ProblemException::notFound();
    }
}
