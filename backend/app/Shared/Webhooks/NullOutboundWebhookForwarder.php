<?php

declare(strict_types=1);

namespace App\Shared\Webhooks;

/** Por defecto no reenvía nada (p. ej. si AUT no está cargado). */
final class NullOutboundWebhookForwarder implements OutboundWebhookForwarder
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
        // no-op
    }
}
