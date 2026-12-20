<?php

declare(strict_types=1);

namespace App\Modules\Automation\Domain;

/**
 * Catálogo de eventos de negocio que un integrador puede suscribir en un webhook
 * saliente. Son acciones de auditoría que REALMENTE ocurren (regla 12: no se ofrece
 * lo que no se emite); cada escritura las registra en `audit_events` y AUT las
 * reenvía a los endpoints activos suscritos. Mantener en sincronía con las acciones
 * reales de los módulos.
 */
final class WebhookEventCatalog
{
    public const EVENTS = [
        'order.created', 'order.approved', 'order.cancelled',
        'invoice.issued', 'invoice.voided', 'invoice.credited',
        'payment.validated', 'payment.refunded',
        'service.created', 'service.renewed',
        'domain.created', 'domain.renewed',
        'ticket.created', 'ticket.updated', 'ticket.assigned',
        'contract.created',
        'lead.created', 'lead.won', 'lead.lost',
        'customer.created', 'customer.updated',
        'complaint.created', 'complaint.responded',
    ];

    public static function isKnown(string $event): bool
    {
        return in_array($event, self::EVENTS, true);
    }
}
