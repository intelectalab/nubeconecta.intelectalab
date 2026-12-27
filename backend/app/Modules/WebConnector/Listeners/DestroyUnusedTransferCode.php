<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Listeners;

use App\Modules\Billing\Events\InvoiceDiscarded;
use App\Modules\Vault\Services\VaultService;

/** Nadie pagó el traslado: el código de autorización del cliente no se conserva (RN-DOM-025). */
final class DestroyUnusedTransferCode
{
    public function __construct(private readonly VaultService $vault) {}

    public function handle(InvoiceDiscarded $event): void
    {
        $this->vault->destroy((string) ($event->custom['domain_purchase']['secret_id'] ?? ''));
    }
}
