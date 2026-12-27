<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services\Domains;

use App\Modules\Domains\Contracts\DomainLookup;
use App\Modules\WebConnector\Contracts\DomainAvailabilityChecker;

/** Disponibilidad con el motor WHOIS propio del módulo Domains. Reservado se informa como registrado: no se puede comprar. */
final class PublicDomainAvailabilityChecker implements DomainAvailabilityChecker
{
    public function __construct(private readonly DomainLookup $lookup) {}

    public function check(string $label, string $tld): string
    {
        return match ($this->lookup->lookup($label, $tld)['status']) {
            'available' => self::AVAILABLE,
            'registered', 'reserved' => self::REGISTERED,
            default => self::UNKNOWN,
        };
    }
}
