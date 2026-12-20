<?php

declare(strict_types=1);

namespace App\Modules\Automation\Services;

use App\Modules\Automation\Domain\WebhookEventCatalog;
use App\Modules\Automation\Jobs\DeliverOutboundWebhook;
use App\Modules\Automation\Models\WebhookEndpoint;
use App\Shared\Webhooks\OutboundWebhookForwarder;
use Illuminate\Support\Facades\Cache;

/**
 * Reenvía cada evento de negocio auditado a los webhooks salientes activos del
 * inquilino que lo tengan suscrito. Encola un job por endpoint; la entrega y los
 * reintentos los hace DeliverOutboundWebhook. Un endpoint acotado a un cliente solo
 * recibe los eventos de ese cliente.
 */
final class OutboundWebhookDispatcher implements OutboundWebhookForwarder
{
    public function forward(
        string $eventId,
        string $organizationId,
        string $action,
        ?string $entityType,
        ?string $entityId,
        ?string $customerId,
        ?array $payload,
    ): void {
        if (! WebhookEventCatalog::isKnown($action)) {
            return;
        }
        // Camino común (sin endpoints): acierto de caché, sin consultar la base.
        if (! self::organizationHasOutboundEndpoints($organizationId)) {
            return;
        }

        $endpoints = WebhookEndpoint::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('direction', 'outbound')
            ->where('is_active', true)
            ->get();

        $envelope = [
            'id' => $eventId,
            'type' => $action,
            'occurred_at' => now()->toIso8601String(),
            'organization_id' => $organizationId,
            'entity' => ['type' => $entityType, 'id' => $entityId],
            'customer_id' => $customerId,
            'data' => $payload ?? [],
        ];

        foreach ($endpoints as $endpoint) {
            if (! in_array($action, (array) $endpoint->events, true)) {
                continue;
            }
            if ($endpoint->customer_id !== null && $endpoint->customer_id !== $customerId) {
                continue;
            }
            DeliverOutboundWebhook::dispatch((string) $endpoint->id, $organizationId, $eventId, $action, $envelope);
        }
    }

    private static function cacheKey(string $organizationId): string
    {
        return "webhooks:has_outbound:{$organizationId}";
    }

    private static function organizationHasOutboundEndpoints(string $organizationId): bool
    {
        return (bool) Cache::remember(self::cacheKey($organizationId), 60, fn (): bool => WebhookEndpoint::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('direction', 'outbound')
            ->where('is_active', true)
            ->exists());
    }

    /** Invalida la caché del guardia tras crear/activar/desactivar/borrar un endpoint. */
    public static function forgetOrganizationCache(string $organizationId): void
    {
        Cache::forget(self::cacheKey($organizationId));
    }
}
