<?php

declare(strict_types=1);

namespace App\Modules\Billing\Connectors;

use App\Modules\Billing\Contracts\EInvoiceConnector;
use App\Modules\Billing\Services\EInvoiceConnectorResolver;

/** Conector por defecto del contenedor: dirige cada operación al proveedor de la empresa emisora del comprobante. */
final class RoutedEInvoiceConnector implements EInvoiceConnector
{
    public function __construct(private readonly EInvoiceConnectorResolver $resolver) {}

    public function name(): string
    {
        return 'einvoice';
    }

    public function submit(array $document, string $idempotencyKey): array
    {
        return $this->for($document)->submit($document, $idempotencyKey);
    }

    public function void(string $reference, string $reason, string $idempotencyKey, array $document = []): array
    {
        return $this->for($document)->void($reference, $reason, $idempotencyKey, $document);
    }

    public function status(array $document, string $operation = 'issue', ?string $reference = null): array
    {
        return $this->for($document)->status($document, $operation, $reference);
    }

    /** @param array<string, mixed> $document */
    private function for(array $document): EInvoiceConnector
    {
        return $this->resolver->forIssuer($document['issuer']['tax_id'] ?? null, $document['einvoice_provider'] ?? null);
    }
}
