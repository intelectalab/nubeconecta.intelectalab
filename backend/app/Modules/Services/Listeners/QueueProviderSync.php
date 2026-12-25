<?php

declare(strict_types=1);

namespace App\Modules\Services\Listeners;

use App\Modules\Services\Events\ServiceCancelled;
use App\Modules\Services\Events\ServiceReactivated;
use App\Modules\Services\Events\ServiceSuspended;
use App\Modules\Services\Jobs\SyncProviderAfterStatusChange;

/** Suspensión, reactivación y baja comercial → orden al proveedor o tarea manual (RN-SRV-005). */
final class QueueProviderSync
{
    public function handle(ServiceSuspended|ServiceReactivated|ServiceCancelled $event): void
    {
        SyncProviderAfterStatusChange::dispatch($event->organizationId, $event->serviceId, match (true) {
            $event instanceof ServiceSuspended => 'suspend',
            $event instanceof ServiceReactivated => 'reactivate',
            default => 'cancel',
        });
    }
}
