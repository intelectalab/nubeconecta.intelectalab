<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Events;

/** Cuenta inquilina cerrada (estado final; fija data_purge_after). */
final class TenantClosed extends TenantStatusChanged {}
