<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Listeners;

use App\Modules\Tenancy\Events\TenantCancelled;
use App\Modules\Tenancy\Jobs\ExportTenantData;
use Throwable;

/**
 * Al cancelarse una cuenta (RN-TEN-010) genera la exportación de sus datos. Un fallo de la
 * exportación no deshace la cancelación: se reporta y el job (idempotente) puede reintentarse.
 */
final class ExportTenantDataOnCancel
{
    public function handle(TenantCancelled $event): void
    {
        try {
            ExportTenantData::dispatch($event->tenantAccountId);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
