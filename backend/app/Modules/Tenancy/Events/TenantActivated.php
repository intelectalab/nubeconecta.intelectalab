<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Events;

/** Cuenta inquilina pasa a activa (desde prueba, mora o suspensión). */
final class TenantActivated extends TenantStatusChanged {}
