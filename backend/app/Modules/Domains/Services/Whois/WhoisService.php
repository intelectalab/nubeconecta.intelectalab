<?php

declare(strict_types=1);

namespace App\Modules\Domains\Services\Whois;

use App\Modules\Domains\Contracts\DomainLookup;
use App\Modules\Domains\Models\WhoisLookup;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Consulta con caché, límite por visitante, captcha y registro de uso (RN-DOM-015 a RN-DOM-017). */
final class WhoisService
{
    /** Tiempo total para verificar sugerencias: la búsqueda del visitante no puede quedar esperando. */
    private const SUGGESTION_BUDGET_SECONDS = 5.0;

    public function __construct(
        private readonly DomainLookup $registry,
        private readonly SettingsReader $settings,
        private readonly CurrentOrganization $organization,
    ) {}

    /** @return array{status: string, whois: ?array<string, mixed>, protocol: ?string, cached: bool, ms: int, checked_at: string} */
    public function lookup(string $label, string $tld): array
    {
        $key = 'whois:'.$label.'.'.$tld;
        if (is_array($hit = Cache::get($key))) {
            return ['cached' => true, 'ms' => 0] + $hit;
        }
        $start = microtime(true);
        $result = $this->registry->lookup($label, $tld) + ['checked_at' => now()->toIso8601String()];
        $minutes = $this->settings->int('web_connector.whois.cache_minutes', 10);
        if ($result['status'] !== 'unknown' && $minutes > 0) {
            Cache::put($key, $result, $minutes * 60); // un fallo nunca se guarda
        }

        return ['cached' => false, 'ms' => (int) round((microtime(true) - $start) * 1000)] + $result;
    }

    /**
     * Frena al visitante antes de consultar. `$captcha` devuelve null si no hay captcha configurado.
     *
     * @param  array{brand_id: string, wp_site_id: ?string, visitor_hash: string}  $visitor
     * @param  callable(): ?bool  $captcha
     * @return array{used: int, limit: int, captcha_after: int, captcha_verified: bool}
     */
    public function guardVisitor(array $visitor, string $label, string $tld, callable $captcha): array
    {
        $limit = max(1, $this->settings->int('web_connector.whois.limit_per_visitor_per_hour', 30));
        $after = max(1, $this->settings->int('web_connector.whois.captcha_after_lookups', 10));
        $used = $this->recent($visitor['visitor_hash']);
        if ($used >= $limit) {
            $this->blocked($visitor, $label, $tld, 'rate_limited');
            $oldest = DB::table('whois_lookups')->where('organization_id', $this->organization->id())->where('visitor_hash', $visitor['visitor_hash'])
                ->where('created_at', '>', now()->subHour())->whereNotIn('result', ['rate_limited', 'captcha_required'])->min('created_at');
            $retry = $oldest === null ? 60 : (int) max(1, now()->diffInSeconds(\Carbon\CarbonImmutable::parse($oldest)->addHour(), false));
            throw new ProblemException(429, 'rate_limited', 'Hizo muchas consultas seguidas. Intente de nuevo en unos minutos.', ['retry_after' => $retry], ['Retry-After' => (string) $retry]);
        }
        $verified = false;
        if ($used >= $after) {
            $answer = $captcha();
            if ($answer === false) {
                $this->blocked($visitor, $label, $tld, 'captcha_required');
                throw new ProblemException(429, 'captcha_required', 'Confirme que no es un robot para seguir consultando.');
            }
            $verified = $answer === true;
        }

        return ['used' => $used, 'limit' => $limit, 'captcha_after' => $after, 'captcha_verified' => $verified];
    }

    /**
     * @param  array{brand_id: string, wp_site_id: ?string, visitor_hash: string}  $visitor
     * @param  array{status: string, cached: bool, ms: int}  $result
     */
    public function record(array $visitor, string $kind, string $label, string $tld, array $result, bool $captchaVerified = false): void
    {
        WhoisLookup::query()->create($visitor + [
            'query_kind' => $kind, 'domain_name' => $label.'.'.$tld, 'tld' => $tld, 'result' => $result['status'],
            'captcha_verified' => $captchaVerified, 'served_from_cache' => $result['cached'], 'response_ms' => $result['ms'],
        ]);
    }

    /**
     * Nombres libres parecidos. Solo devuelve los verificados como disponibles.
     *
     * @param  list<string>  $sellable
     * @param  list<string>  $requested
     * @return list<array{label: string, tld: string, kind: 'name'|'extension'}>
     */
    public function suggestions(string $label, string $tld, array $sellable, array $requested): array
    {
        $max = max(0, $this->settings->int('web_connector.whois.suggestions_max', 8));
        $candidates = [];
        foreach (array_diff($sellable, $requested, [$tld]) as $other) {
            $candidates[] = ['label' => $label, 'tld' => $other, 'kind' => 'extension'];
        }
        if (! str_starts_with($label, 'xn--')) {
            foreach (['mi'.$label, $label.'peru', $label.'online', 'grupo'.$label] as $name) {
                if (strlen($name) <= 63) {
                    $candidates[] = ['label' => $name, 'tld' => $tld, 'kind' => 'name'];
                }
            }
        }
        $free = [];
        $deadline = microtime(true) + self::SUGGESTION_BUDGET_SECONDS;
        foreach ($candidates as $candidate) {
            if (count($free) >= $max || microtime(true) >= $deadline) {
                break;
            }
            if ($this->lookup($candidate['label'], $candidate['tld'])['status'] === 'available') {
                $free[] = $candidate;
            }
        }

        return $free;
    }

    /** Solo los campos públicos que el administrador permite. @return array<string, mixed>|null */
    public function publicFields(?array $whois): ?array
    {
        if ($whois === null) {
            return null;
        }
        $allowed = array_intersect((array) $this->settings->get('web_connector.whois.public_fields', []), ['registrar', 'created_at', 'updated_at', 'expires_at', 'status', 'nameservers', 'dnssec']);

        return array_intersect_key($whois, array_flip($allowed));
    }

    private function recent(string $hash): int
    {
        return (int) DB::selectOne('SELECT hub_whois_recent_count(?::uuid, ?::char(64), 60) AS n', [$this->organization->id(), $hash])->n;
    }

    /** Una fila por visitante, resultado y minuto: insistir no llena la tabla. */
    private function blocked(array $visitor, string $label, string $tld, string $result): void
    {
        if (Cache::add('whois-blocked:'.$this->organization->id().':'.$visitor['visitor_hash'].':'.$result, 1, 60)) {
            $this->record($visitor, 'availability', $label, $tld, ['status' => $result, 'cached' => false, 'ms' => 0]);
        }
    }
}
