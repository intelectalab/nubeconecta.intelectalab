<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Se eliminó un borrador sin número. Como la fila ya no existe, lleva los datos de origen. */
final class InvoiceDiscarded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param array<string, mixed> $custom */
    public function __construct(
        public readonly string $organizationId,
        public readonly string $invoiceId,
        public readonly string $customerId,
        public readonly array $custom,
    ) {}
}
