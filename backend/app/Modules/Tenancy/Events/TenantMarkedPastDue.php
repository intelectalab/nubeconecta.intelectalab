<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Events;

/** Cuenta inquilina pasa a mora (past_due). */
final class TenantMarkedPastDue extends TenantStatusChanged {}
