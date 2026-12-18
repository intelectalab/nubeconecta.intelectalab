<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

/**
 * Implementación real de {@see DnsResolver} con `dns_get_record`. No lanza por
 * fallos de red ni por hosts inexistentes: devuelve lista vacía o null (el
 * verificador lo trata como "aún sin verificar").
 */
final class SystemDnsResolver implements DnsResolver
{
    public function txtRecords(string $host): array
    {
        $records = @dns_get_record($host, DNS_TXT);
        if ($records === false) {
            return [];
        }

        $out = [];
        foreach ($records as $r) {
            if (isset($r['txt']) && $r['txt'] !== '') {
                $out[] = (string) $r['txt'];
            }
        }

        return $out;
    }

    public function cnameTarget(string $host): ?string
    {
        $records = @dns_get_record($host, DNS_CNAME);
        if ($records === false || $records === []) {
            return null;
        }

        foreach ($records as $r) {
            if (isset($r['target']) && $r['target'] !== '') {
                return rtrim((string) $r['target'], '.');
            }
        }

        return null;
    }
}
