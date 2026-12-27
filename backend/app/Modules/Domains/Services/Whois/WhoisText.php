<?php

declare(strict_types=1);

namespace App\Modules\Domains\Services\Whois;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Lee la respuesta de texto del WHOIS, que cambia según el registro. Solo extrae los
 * campos de esta clase: nombre, correo, teléfono y dirección del titular se ignoran.
 */
final class WhoisText
{
    /** @return 'available'|'registered'|'reserved'|'unknown' */
    public static function status(string $text, string $domain): string
    {
        if (trim($text) === '') {
            return 'unknown';
        }
        // Las respuestas negativas varían bastante entre registros. Se evalúan primero para que una
        // etiqueta de estado no las marque como registradas.
        if (preg_match('/\b(?:No Object Found|No match(?: for)?|NOT FOUND|No Data Found|Domain not found|Object does not exist|No entries found)\b|\bStatus\s*:\s*(?:free|available)\b|\bis available for registration\b/i', $text) === 1) {
            return 'available';
        }
        if (preg_match('/\b(?:Domain )?Status\s*:\s*reserved\b|\breserved (?:name|domain|by the registry)\b/i', $text) === 1) {
            return 'reserved';
        }
        if (preg_match('/\b(?:Sponsoring Registrar|Registrar|Registry Domain ID|Creation Date|Created On|Registered On)\s*:/i', $text) === 1
            || preg_match('/\bDomain(?: Name)?\s*:\s*'.preg_quote($domain, '/').'\b/i', $text) === 1
            || preg_match('/\bDomain Status\s*:\s*(?!free\b|available\b|unknown\b|not found\b)[a-z][a-z0-9_-]*/i', $text) === 1) {
            return 'registered';
        }

        return 'unknown';
    }

    /** @return array{registrar: ?string, created_at: ?string, updated_at: ?string, expires_at: ?string, status: list<string>, nameservers: list<string>, dnssec: ?bool} */
    public static function parse(string $text): array
    {
        $first = fn (string $labels): ?string => preg_match('/^[ \t]*(?:'.$labels.')[ \t]*:[ \t]*(\S.*)$/im', $text, $m) === 1 ? self::clean($m[1]) : null;
        $all = function (string $labels) use ($text): array {
            preg_match_all('/^[ \t]*(?:'.$labels.')[ \t]*:[ \t]*(\S+)/im', $text, $m);

            return $m[1];
        };
        $dnssec = strtolower((string) $first('DNSSEC'));

        return [
            'registrar' => $first('Sponsoring Registrar|Registrar Name|Registrar'),
            'created_at' => self::date((string) $first('Creation Date|Created On|Created Date|Created|Registered On|Registration Date')),
            'updated_at' => self::date((string) $first('Updated Date|Last Updated On|Last Updated|Last Modified|Changed')),
            'expires_at' => self::date((string) $first('Registry Expiry Date|Registrar Registration Expiration Date|Expiration Date|Expiry Date|Expires On|Expires|Paid-till')),
            'status' => array_slice(array_values(array_unique($all('Domain Status|Status'))), 0, 20),
            'nameservers' => array_slice(array_values(array_unique(array_filter(array_map(self::host(...), $all('Name Server|Name Servers|Nameserver|Nserver'))))), 0, 20),
            'dnssec' => $dnssec === '' ? null : ! str_contains($dnssec, 'unsigned') && ! in_array($dnssec, ['no', 'inactive'], true),
        ];
    }

    public static function date(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/\d{4}/', $value) !== 1) {
            return null;
        }
        try {
            $date = CarbonImmutable::parse($value);

            return $date->year >= 1985 && $date->year <= 2150 ? $date->toDateString() : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function host(string $value): ?string
    {
        $host = strtolower(rtrim(trim($value), '.'));

        return preg_match('/^(?=.{1,253}$)[a-z0-9_]([a-z0-9_-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host) === 1 ? $host : null;
    }

    public static function clean(string $value): string
    {
        return mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', mb_scrub($value))), 0, 160);
    }
}
