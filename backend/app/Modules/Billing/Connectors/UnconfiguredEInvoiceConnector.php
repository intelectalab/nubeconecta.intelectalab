<?php

declare(strict_types=1);

namespace App\Modules\Billing\Connectors;

use App\Modules\Billing\Contracts\EInvoiceConnector;

/** Empresa emisora sin proveedor utilizable: todo queda en `error` y el comprobante sigue `pending`. */
final class UnconfiguredEInvoiceConnector implements EInvoiceConnector
{
    public const CODE = 'HUB-SIN-PROVEEDOR';

    public function __construct(
        private readonly string $driver,
        private readonly string $message = 'La empresa emisora no tiene un proveedor de facturación electrónica conectado. Conéctelo en Servicios externos.',
    ) {}

    public function name(): string
    {
        return $this->driver;
    }

    public function submit(array $document, string $idempotencyKey): array
    {
        return $this->error();
    }

    public function void(string $reference, string $reason, string $idempotencyKey, array $document = []): array
    {
        return $this->error();
    }

    public function status(array $document, string $operation = 'issue', ?string $reference = null): array
    {
        return $this->error();
    }

    private function error(): array
    {
        return ['status' => 'error', 'provider' => $this->driver, 'reference' => null, 'code' => self::CODE, 'message' => $this->message, 'cdr' => null, 'simulated' => false];
    }
}
