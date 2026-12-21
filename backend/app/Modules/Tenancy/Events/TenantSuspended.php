<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Events;

/** Cuenta inquilina suspendida (panel en solo lectura). */
final class TenantSuspended extends TenantStatusChanged {}
