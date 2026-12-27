<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/**
 * Conector del proveedor de facturación electrónica (docs/08 §21): emitir, comunicar
 * la baja y consultar el estado. Cada empresa emisora usa el suyo (EInvoiceConnectorResolver).
 *
 * Estados del resultado:
 *  - accepted   SUNAT aceptó.
 *  - pending    el proveedor lo recibió y espera a SUNAT; se consulta después.
 *  - rejected   rechazado: hay que corregir; no se reintenta solo.
 *  - error      no se sabe si llegó o no hay conexión; se reintenta consultando antes.
 *  - not_found  solo en `status()`: el proveedor no lo tiene.
 *
 * `simulated` es true solo en el conector de simulación. `files` son enlaces del
 * proveedor al XML, CDR y PDF; el sistema guarda copia del XML y del CDR.
 *
 * @phpstan-type Result array{status: 'accepted'|'pending'|'rejected'|'error'|'not_found', provider: string, reference: ?string, code: ?string, message: string, cdr: ?array<string, mixed>, simulated: bool, files?: array{xml?: ?string, cdr?: ?string, pdf?: ?string}}
 */
interface EInvoiceConnector
{
    public function name(): string;

    /**
     * @param  array<string, mixed>  $document  comprobante ya numerado (emisor, cliente, líneas, totales)
     * @return Result
     */
    public function submit(array $document, string $idempotencyKey): array;

    /**
     * @param  array<string, mixed>  $document
     * @return Result
     */
    public function void(string $reference, string $reason, string $idempotencyKey, array $document = []): array;

    /**
     * @param  array<string, mixed>  $document
     * @param  'issue'|'void'  $operation
     * @return Result
     */
    public function status(array $document, string $operation = 'issue', ?string $reference = null): array;
}
