<?php

declare(strict_types=1);

namespace App\Modules\Domains\Services\Whois;

use App\Shared\Http\Problem\ProblemException;

/** Normaliza lo que escribe una persona («https://www.Mi-Empresa.pe/x», «mi empresa», «ñandú.pe»). */
final class DomainName
{
    /** @return array{0: string, 1: ?string} etiqueta en minúsculas o punycode y extensión, si la escribió */
    public static function split(string $input): array
    {
        $value = mb_strtolower(trim($input));
        $value = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $value);
        $value = (string) preg_replace('#[/?\#:].*$#s', '', $value);
        $value = trim((string) preg_replace(['/^www\./', '/\s+/u'], '', $value), '.');
        [$label, $tld] = array_pad(explode('.', $value, 2), 2, null);
        $label = self::ascii((string) $label);
        if (preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $label) !== 1) {
            throw ProblemException::validation(['domain' => ['Escriba un nombre con letras, números o guiones, sin guion al inicio ni al final.']]);
        }
        if ($tld !== null && preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/', $tld) !== 1) {
            throw ProblemException::validation(['domain' => ['La extensión no es válida.']]);
        }

        return [$label, $tld];
    }

    private static function ascii(string $label): string
    {
        if (preg_match('/^[\x20-\x7e]*$/', $label) === 1 || ! function_exists('idn_to_ascii')) {
            return $label;
        }

        return (string) idn_to_ascii($label, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
    }
}
