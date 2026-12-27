<?php

declare(strict_types=1);

namespace App\Modules\Domains\Services\Whois;

use App\Modules\Domains\Contracts\DomainLookup;
use App\Modules\WebConnector\Contracts\WhoisClient;
use App\Shared\Http\OutboundUrlGuard;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Orden de consulta por extensión:
 *  1. WHOIS del servidor fijado en `hub.domain_availability.whois` (.pe y sus variantes).
 *  2. RDAP, con el directorio oficial de IANA (https, cacheado 24 h, sin redirecciones).
 *  3. WHOIS del servidor que IANA publica para la extensión, si no tiene RDAP.
 * Todo destino pasa por OutboundUrlGuard. Cualquier duda es `unknown`.
 */
final class RegistryLookup implements DomainLookup
{
    private const UNKNOWN = ['status' => 'unknown', 'whois' => null, 'protocol' => null];

    public function __construct(private readonly WhoisClient $whois, private readonly OutboundUrlGuard $guard) {}

    public function lookup(string $label, string $tld): array
    {
        $domain = $label.'.'.$tld;
        try {
            $hosts = (array) config('hub.domain_availability.whois', []);
            if (isset($hosts[$tld])) {
                return $this->viaWhois((string) $hosts[$tld], $domain);
            }
            $last = substr((string) strrchr('.'.$tld, '.'), 1);
            $base = $this->rdapBase($last);
            if ($base !== null) {
                return $this->viaRdap($base, $domain);
            }
            $host = $this->ianaWhoisHost($last);

            return $host === null ? self::UNKNOWN : $this->viaWhois($host, $domain);
        } catch (Throwable) {
            return self::UNKNOWN;
        }
    }

    private function viaWhois(string $host, string $domain): array
    {
        $text = $this->whois->query($host, $domain);
        $status = $text === null ? 'unknown' : WhoisText::status($text, $domain);

        return ['status' => $status, 'whois' => $status === 'registered' ? WhoisText::parse((string) $text) : null, 'protocol' => $status === 'unknown' ? null : 'whois'];
    }

    private function viaRdap(string $base, string $domain): array
    {
        $url = rtrim($base, '/').'/domain/'.rawurlencode($domain);
        $options = ['allow_redirects' => false, 'http_errors' => false];
        if (($pins = $this->guard->pins($url, $this->guard->check($url))) !== []) {
            $options['curl'] = [CURLOPT_RESOLVE => $pins];
        }
        try {
            $response = Http::timeout((int) config('hub.domain_availability.timeout_seconds', 4))->connectTimeout(3)
                ->withOptions($options)->withHeaders(['Accept' => 'application/rdap+json, application/json'])->get($url);
        } catch (RequestException $e) {
            $response = $e->response; // 404 llega como excepción si el cliente HTTP lanza en errores
        }

        return match ($response->status()) {
            404 => ['status' => 'available', 'whois' => null, 'protocol' => 'rdap'],
            200 => self::fromRdap((array) $response->json()),
            default => self::UNKNOWN,
        };
    }

    /**
     * Solo datos del registro. Las entidades del titular, administrativo o técnico no se leen.
     *
     * @param  array<string, mixed>  $rdap
     */
    private static function fromRdap(array $rdap): array
    {
        $events = [];
        foreach ((array) ($rdap['events'] ?? []) as $event) {
            if (is_array($event) && is_string($event['eventAction'] ?? null)) {
                $events[$event['eventAction']] ??= WhoisText::date((string) ($event['eventDate'] ?? ''));
            }
        }
        $registrar = null;
        foreach ((array) ($rdap['entities'] ?? []) as $entity) {
            if (! is_array($entity) || ! in_array('registrar', (array) ($entity['roles'] ?? []), true)) {
                continue;
            }
            foreach ((array) ($entity['vcardArray'][1] ?? []) as $property) {
                if (is_array($property) && ($property[0] ?? null) === 'fn' && is_string($property[3] ?? null)) {
                    $registrar = WhoisText::clean($property[3]);
                }
            }
        }
        $statuses = array_values(array_unique(array_filter(array_map(fn ($s) => is_string($s) ? WhoisText::clean($s) : null, (array) ($rdap['status'] ?? [])))));
        $servers = array_values(array_unique(array_filter(array_map(fn ($n) => WhoisText::host((string) (is_array($n) ? ($n['ldhName'] ?? '') : '')), (array) ($rdap['nameservers'] ?? [])))));
        $signed = $rdap['secureDNS']['delegationSigned'] ?? null;

        return ['status' => in_array('reserved', array_map('strtolower', $statuses), true) ? 'reserved' : 'registered', 'protocol' => 'rdap', 'whois' => [
            'registrar' => $registrar, 'created_at' => $events['registration'] ?? null, 'updated_at' => $events['last changed'] ?? null, 'expires_at' => $events['expiration'] ?? null,
            'status' => array_slice($statuses, 0, 20), 'nameservers' => array_slice($servers, 0, 20), 'dnssec' => is_bool($signed) ? $signed : null,
        ]];
    }

    /** Servidor RDAP https de la extensión (última etiqueta) según el directorio de IANA. */
    private function rdapBase(string $last): ?string
    {
        $map = Cache::remember('domain-availability:rdap-bootstrap', 86400, function (): array {
            $url = (string) config('hub.domain_availability.rdap_bootstrap_url');
            $this->guard->check($url);
            $response = Http::timeout(5)->withOptions(['allow_redirects' => false])->acceptJson()->get($url);
            $map = [];
            foreach ($response->successful() ? (array) $response->json('services', []) : [] as $service) {
                $https = array_values(array_filter((array) ($service[1] ?? []), fn ($u) => is_string($u) && str_starts_with($u, 'https://')));
                foreach ((array) ($service[0] ?? []) as $t) {
                    if ($https !== [] && is_string($t)) {
                        $map[strtolower($t)] = $https[0];
                    }
                }
            }
            if ($map === []) {
                throw new RuntimeException('Bootstrap RDAP vacío.'); // una excepción no se cachea
            }

            return $map;
        });

        return $map[$last] ?? null;
    }

    /** Servidor WHOIS que IANA publica para una extensión sin RDAP. */
    private function ianaWhoisHost(string $last): ?string
    {
        $root = (string) config('hub.domain_availability.iana_whois', 'whois.iana.org');
        $key = 'domain-availability:iana-whois:'.$last;
        if ($root === '' || is_string($cached = Cache::get($key))) {
            return ($cached ?? '') !== '' ? $cached : null;
        }
        $text = $this->whois->query($root, $last);
        if ($text === null) {
            return null; // un fallo no se recuerda
        }
        $host = preg_match('/^whois:\s*([a-z0-9.-]+)\s*$/im', $text, $m) === 1 ? (string) WhoisText::host($m[1]) : '';
        Cache::put($key, $host, 86400);

        return $host !== '' ? $host : null;
    }
}
