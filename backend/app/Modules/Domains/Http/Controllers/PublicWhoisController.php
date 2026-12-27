<?php

declare(strict_types=1);

namespace App\Modules\Domains\Http\Controllers;

use App\Modules\Domains\Services\Whois\DomainName;
use App\Modules\Domains\Services\Whois\WhoisService;
use App\Modules\WebConnector\Contracts\CaptchaVerifier;
use App\Modules\WebConnector\Http\Concerns\ThrottlesPublicVisitors;
use App\Modules\WebConnector\Services\Domains\DomainPriceCatalog;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /public/wp/whois (wpLookupDomain): disponibilidad, precios, WHOIS público y sugerencias para `[hub_whois]` y el widget. */
final class PublicWhoisController
{
    use ThrottlesPublicVisitors;

    private const MAX_TLDS = 8;

    public function __construct(private readonly WhoisService $whois, private readonly DomainPriceCatalog $catalog, private readonly CaptchaVerifier $captcha) {}

    public function show(Request $request): JsonResponse
    {
        $site = $request->attributes->get('wp_site');
        $bool = ['sometimes', 'in:0,1,true,false'];
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
            'tlds' => ['sometimes', 'string', 'max:300', 'regex:/^\.?[a-z0-9-]+(\.[a-z0-9-]+)*(,\.?[a-z0-9-]+(\.[a-z0-9-]+)*)*$/'],
            'suggestions' => $bool, 'whois' => $bool, 'currency' => ['sometimes', 'in:PEN,USD'], 'captcha_token' => ['sometimes', 'nullable', 'string', 'max:4096'],
        ]);
        [$label, $typed] = DomainName::split($data['domain']);
        $asked = isset($data['tlds']) ? array_map(fn ($t) => ltrim(trim($t), '.'), explode(',', $data['tlds'])) : [];

        $prices = [];
        foreach ($this->catalog->prices($site->organization_id, $data['currency'] ?? 'PEN') as $row) {
            $prices[$row['tld']] = $row;
        }
        $defaults = array_keys(array_filter($prices, fn (array $p) => $p['featured'])) ?: array_slice(array_keys($prices), 0, 3);
        $tlds = array_values(array_unique(array_filter([$typed, ...($asked !== [] ? $asked : ($typed === null ? $defaults : []))])));
        if ($tlds === []) {
            throw new ProblemException(409, 'no_sellable_extensions', 'Esta web todavía no tiene extensiones de dominio a la venta.');
        }
        if (count($tlds) > self::MAX_TLDS) {
            throw ProblemException::validation(['tlds' => ['Máximo '.self::MAX_TLDS.' extensiones por consulta.']]);
        }

        $ip = $this->visitorIp($request);
        $visitor = ['brand_id' => (string) $site->brand_id, 'wp_site_id' => (string) $site->id, 'visitor_hash' => $this->visitorIpHash($ip)];
        // Tope por sitio: rotar de IP no lo evade.
        $this->assertVisitorWithinLimit('wcn-domain', $site->organization_id, $visitor['visitor_hash'], max(1, (int) config('hub.domain_availability.requests_per_ip_per_10min', 30)), 'Demasiadas consultas desde esta conexión. Intente de nuevo en unos minutos.');
        $this->recordVisitorHit('wcn-domain', $site->organization_id, $visitor['visitor_hash'], 600);
        $quota = $this->whois->guardVisitor($visitor, $label, $tlds[0], fn (): ?bool => $this->captcha->enabled() ? $this->captcha->verify($data['captcha_token'] ?? null, $ip) : null);

        $withWhois = $request->boolean('whois', true);
        $results = [];
        foreach ($tlds as $tld) {
            $result = isset($prices[$tld]) ? $this->whois->lookup($label, $tld) : ['status' => 'unsupported', 'whois' => null, 'cached' => false, 'ms' => 0, 'checked_at' => now()->toIso8601String()];
            $this->whois->record($visitor, $result['status'] === 'registered' && $withWhois ? 'whois' : 'availability', $label, $tld, $result, $quota['captcha_verified']);
            $results[] = self::present($label, $tld, $result, $prices[$tld] ?? null) + ['whois' => $withWhois ? $this->whois->publicFields($result['whois']) : null];
        }

        $suggestions = [];
        if ($request->boolean('suggestions', true) && $results[0]['status'] !== 'available' && isset($prices[$tlds[0]])) {
            foreach ($this->whois->suggestions($label, $tlds[0], array_keys($prices), $tlds) as $s) {
                $suggestions[] = ['domain' => $s['label'].'.'.$s['tld'], 'kind' => $s['kind'], 'available' => true, 'register_price' => self::money($prices[$s['tld']], 'register')];
            }
        }
        $used = $quota['used'] + count($tlds);
        $response = response()->json([
            'data' => $results[0] + ['suggestions' => $suggestions, 'results' => $results],
            'meta' => ['lookups_left_this_hour' => max(0, $quota['limit'] - $used), 'captcha_required_next' => $this->captcha->enabled() && $used >= $quota['captcha_after']],
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /** @return array<string, mixed> */
    private static function present(string $label, string $tld, array $result, ?array $price): array
    {
        return [
            'domain' => $label.'.'.$tld, 'tld' => $tld, 'status' => $result['status'],
            'transfer_allowed' => $result['status'] === 'registered' && ($price['allows_transfer_in'] ?? false),
            'prices' => $price === null ? null : ['register' => self::money($price, 'register'), 'renew' => self::money($price, 'renew'), 'transfer' => self::money($price, 'transfer')],
            'checked_at' => $result['checked_at'], 'source' => $result['cached'] ? 'cache' : 'registry',
        ];
    }

    private static function money(array $price, string $operation): ?array
    {
        return $price[$operation.'_minor'] === null ? null : ['amount_minor' => $price[$operation.'_minor'], 'total_minor' => $price[$operation.'_total_minor'], 'tax_included' => $price['tax_included'], 'currency' => $price['currency']];
    }
}
