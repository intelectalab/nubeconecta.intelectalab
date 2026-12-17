<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Nota de crédito o débito emitida contra un comprobante (docs/03 §3, `draft → issued`
 * de la nota). `originalStatus` es el estado del comprobante corregido tras aplicar la nota.
 */
final class NoteIssued implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $organizationId,
        public readonly string $noteId,
        public readonly string $type,
        public readonly string $originalInvoiceId,
        public readonly string $customerId,
        public readonly string $originalStatus,
    ) {}
}
