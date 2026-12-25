<?php

declare(strict_types=1);

namespace App\Modules\Services\Http\Resources;

/** La solicitud como la ve el cliente. */
final class PortalServiceRequestResource extends ServiceRequestResource
{
    protected bool $portal = true;
}
