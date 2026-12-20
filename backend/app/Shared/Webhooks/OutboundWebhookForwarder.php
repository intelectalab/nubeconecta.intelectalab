<?php

declare(strict_types=1);

namespace App\Shared\Webhooks;

/**
 * Puente desde la auditoría (toda escritura de negocio) hacia los webhooks salientes
 * de AUT, sin que Shared dependa del módulo. El AuditLogger llama a forward() tras
 * registrar un evento; la implementación por defecto (NullOutboundWebhookForwarder)
 * no hace nada, y AUT la reemplaza por el despachador real.
 *
 * El id del evento de auditoría se usa como identificador estable de la entrega
 * (idempotencia y deduplicación).
 */
interface OutboundWebhookForwarder
{
    /** @param array<string, mixed>|null $payload */
    public function forward(
        string $eventId,
        string $organizationId,
        string $action,
        ?string $entityType,
        ?string $entityId,
        ?string $customerId,
        ?array $payload,
    ): void;
}
