<?php

declare(strict_types=1);

namespace App\Modules\Domains\Contracts;

/**
 * Motor WHOIS propio: pregunta directamente al registro de cada extensión (RDAP o WHOIS,
 * puerto 43). No usa servicios de terceros ni claves de registradores.
 *
 * @phpstan-type Whois array{registrar: ?string, created_at: ?string, updated_at: ?string, expires_at: ?string, status: list<string>, nameservers: list<string>, dnssec: ?bool}
 * @phpstan-type Lookup array{status: 'available'|'registered'|'reserved'|'unknown', whois: ?Whois, protocol: 'rdap'|'whois'|null}
 */
interface DomainLookup
{
    /**
     * @param  string  $label  etiqueta LDH en minúsculas o punycode (`miempresa`)
     * @param  string  $tld  extensión sin punto (`pe`, `com.pe`)
     * @return Lookup nunca `available` si el registro no respondió con claridad; nunca datos del titular
     */
    public function lookup(string $label, string $tld): array;
}
