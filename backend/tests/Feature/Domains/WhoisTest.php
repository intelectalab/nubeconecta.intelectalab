<?php

declare(strict_types=1);

namespace Tests\Feature\Domains;

use App\Modules\Domains\Jobs\PurgeWhoisLookups;
use App\Modules\Domains\Services\Whois\WhoisText;
use App\Modules\WebConnector\Contracts\CaptchaVerifier;
use App\Modules\WebConnector\Contracts\WhoisClient;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;

/** Módulo WHOIS propio (RN-DOM-015 a RN-DOM-017). Sin red real: RDAP y WHOIS simulados. */
final class WhoisTest extends SalesFlowTestCase
{
    private string $token = 'hubwp_prueba-whois';

    private object $whois;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.outbound.allow_private_targets' => true, 'hub.domain_availability.requests_per_ip_per_10min' => 1000]);
        Cache::flush();
        $this->org = (string) DB::table('organizations')->value('id');
        $brand = (string) DB::table('brands')->value('id');
        $registrar = (string) Str::uuid();
        DB::table('providers')->insert(['id' => $registrar, 'organization_id' => $this->org, 'code' => 'regw', 'name' => 'Registrador', 'type' => 'registrar']);
        foreach (['pe', 'com', 'io', 'zz'] as $i => $tld) {
            DB::table('domain_extensions')->insert(['id' => Str::uuid(), 'organization_id' => $this->org, 'tld' => $tld, 'default_registrar_id' => $registrar, 'sellable_online' => true, 'is_featured' => $i < 2, 'allows_transfer_in' => true, 'sort_order' => $i]);
            DB::table('domain_tld_prices')->insert(['id' => Str::uuid(), 'organization_id' => $this->org, 'tld' => $tld, 'provider_id' => $registrar, 'operation' => 'register', 'cost_minor' => 100, 'cost_currency' => 'USD', 'price_minor' => 6900, 'currency' => 'PEN', 'effective_from' => now()->subMonth()->toDateString()]);
        }
        $site = (string) Str::uuid();
        DB::table('wp_sites')->insert(['id' => $site, 'organization_id' => $this->org, 'brand_id' => $brand, 'name' => 'Web', 'base_url' => 'https://web.test', 'status' => 'pending', 'kind' => 'wordpress']);
        DB::table('wp_site_tokens')->insert(['id' => Str::uuid(), 'organization_id' => $this->org, 'wp_site_id' => $site, 'name' => 'Plugin', 'token_last_four' => 'hois', 'token_hash' => hash('sha256', $this->token), 'scope' => 'read']);

        $this->whois = new class implements WhoisClient
        {
            /** @var list<string> */
            public array $queried = [];

            public function query(string $host, string $domain): ?string
            {
                $this->queried[] = $host.' '.$domain;

                return match (true) {
                    $domain === 'io' => "domain: IO\nwhois: whois.nic.io\n",
                    $domain === 'zz' => "domain: ZZ\nstatus: ACTIVE\n",
                    str_starts_with($domain, 'caido.') => null,
                    str_starts_with($domain, 'ocupado.') => "Domain Name: {$domain}\nRegistrar: Registro SAC\nRegistrant Name: Juan Secreto\nRegistrant Email: juan@secreto.test\nAdmin Phone: +51.999\nCreation Date: 2015-03-02T00:00:00Z\nRegistry Expiry Date: 2027-03-02\nDomain Status: ok https://icann.org\nName Server: NS1.EJEMPLO.PE\nName Server: ns2.ejemplo.pe\nDNSSEC: unsigned\n",
                    default => "Domain Status: No Object Found\n",
                };
            }
        };
        $this->app->instance(WhoisClient::class, $this->whois);
        Http::fake([
            'data.iana.org/*' => Http::response(['services' => [[['com'], ['https://rdap.verisign.com/com/v1/']]]]),
            'rdap.verisign.com/*' => fn (Request $r) => str_contains($r->url(), '/ocupado.') ? Http::response([
                'ldhName' => 'OCUPADO.COM', 'status' => ['client transfer prohibited'], 'secureDNS' => ['delegationSigned' => true],
                'events' => [['eventAction' => 'registration', 'eventDate' => '2010-05-06T04:00:00Z'], ['eventAction' => 'expiration', 'eventDate' => '2028-05-06T04:00:00Z']],
                'nameservers' => [['ldhName' => 'NS1.EJEMPLO.COM']],
                'entities' => [
                    ['roles' => ['registrant'], 'vcardArray' => ['vcard', [['fn', [], 'text', 'Juan Secreto'], ['email', [], 'text', 'juan@secreto.test']]]],
                    ['roles' => ['registrar'], 'vcardArray' => ['vcard', [['fn', [], 'text', 'Registrador Ejemplo']]]],
                ],
            ]) : Http::response('', 404),
        ]);
    }

    private function web(string $query, string $ip = '203.0.113.9')
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->getJson('/api/v1/public/wp/whois?'.$query, ['Authorization' => 'Bearer '.$this->token, 'X-Hub-Plugin-Version' => '9.0.0', 'X-Hub-Visitor-Ip' => $ip]);
    }

    public function test_public_whois_shows_registry_data_and_never_the_holder(): void
    {
        $r = $this->web('domain=https://www.Ocupado.com/contacto&suggestions=1')->assertOk();
        $r->assertJsonPath('data.domain', 'ocupado.com')->assertJsonPath('data.status', 'registered')->assertJsonPath('data.source', 'registry')
            ->assertJsonPath('data.whois', ['registrar' => 'Registrador Ejemplo', 'created_at' => '2010-05-06', 'expires_at' => '2028-05-06', 'status' => ['client transfer prohibited'], 'nameservers' => ['ns1.ejemplo.com']])
            ->assertJsonPath('data.prices.register', ['amount_minor' => 6900, 'total_minor' => 8142, 'tax_included' => true, 'currency' => 'PEN'])->assertJsonPath('meta.lookups_left_this_hour', 29);
        $this->assertStringNotContainsString('ecreto', $r->getContent());
        $domains = array_column($r->json('data.suggestions'), 'domain');
        $this->assertContains('miocupado.com', $domains);
        $this->assertNotContains('ocupado.pe', $domains, 'solo se sugieren nombres libres');

        // El texto WHOIS de .pe trae datos del titular: no salen ni se guardan.
        $pe = $this->web('domain=ocupado.pe&suggestions=0')->assertOk();
        $pe->assertJsonPath('data.whois.registrar', 'Registro SAC')->assertJsonPath('data.whois.expires_at', '2027-03-02')->assertJsonPath('data.whois.nameservers', ['ns1.ejemplo.pe', 'ns2.ejemplo.pe']);
        $this->assertStringNotContainsString('ecreto', $pe->getContent().json_encode(DB::table('whois_lookups')->get()));
        $row = DB::table('whois_lookups')->where('domain_name', 'ocupado.pe')->first();
        $this->assertSame(['whois', 'registered', 64], [$row->query_kind, $row->result, strlen($row->visitor_hash)]);
        $this->assertStringNotContainsString('203.0.113.9', json_encode($row));
    }

    public function test_free_unknown_unsupported_and_cache(): void
    {
        $this->web('domain=libre&suggestions=0')->assertOk()->assertJsonPath('data.results.0.domain', 'libre.pe')->assertJsonPath('data.results.1.domain', 'libre.com')
            ->assertJsonPath('data.results.0.status', 'available')->assertJsonPath('data.whois', null);
        $n = count($this->whois->queried);
        $this->web('domain=libre.pe&suggestions=0')->assertJsonPath('data.source', 'cache');
        $this->assertCount($n, $this->whois->queried);

        // Registro caído: nunca «disponible», y no se guarda en caché.
        $this->web('domain=caido.pe&suggestions=0')->assertJsonPath('data.status', 'unknown');
        $n = count($this->whois->queried);
        $this->web('domain=caido.pe&suggestions=0')->assertJsonPath('data.status', 'unknown');
        $this->assertCount($n + 1, $this->whois->queried);

        // Sin RDAP: IANA indica el servidor. Sin servidor: desconocido. Extensión que no se vende: no se consulta.
        $this->web('domain=ocupado.io&suggestions=0')->assertJsonPath('data.status', 'registered');
        $this->assertContains('whois.nic.io ocupado.io', $this->whois->queried);
        $this->web('domain=libre.zz&suggestions=0')->assertJsonPath('data.status', 'unknown');
        $this->web('domain=libre.xyz&suggestions=0')->assertJsonPath('data.status', 'unsupported');

        foreach (['-mal-', 'a_b.pe', '..', 'x.p_e'] as $bad) {
            $this->assertProblem($this->web('domain='.urlencode($bad)), 422, 'validation_failed');
        }
        $this->web('domain='.urlencode('ñandú.pe').'&suggestions=0')->assertOk()->assertJsonPath('data.domain', 'xn--and-6ma2c.pe');
    }

    public function test_visitor_limit_and_captcha(): void
    {
        $this->app->instance(CaptchaVerifier::class, new class implements CaptchaVerifier
        {
            public function enabled(): bool
            {
                return true;
            }

            public function verify(?string $token, string $visitorIp): bool
            {
                return $token === 'bien';
            }

            public function provider(): ?string
            {
                return 'turnstile';
            }

            public function siteKey(): ?string
            {
                return '0xSITEKEY';
            }
        });
        for ($i = 0; $i < 10; $i++) {
            $last = $this->web("domain=n{$i}.pe&suggestions=0")->assertOk();
        }
        $last->assertJsonPath('meta.captcha_required_next', true);
        $n = count($this->whois->queried);
        $this->assertProblem($this->web('domain=n11.pe'), 429, 'captcha_required');
        $this->assertCount($n, $this->whois->queried, 'una consulta frenada no llega al registro');
        for ($i = 11; $i < 31; $i++) {
            $this->web("domain=n{$i}.pe&suggestions=0&captcha_token=bien")->assertOk();
        }
        $this->assertProblem($this->web('domain=n40.pe&captcha_token=bien')->assertHeader('Retry-After'), 429, 'rate_limited');
        $this->web('domain=n40.pe&suggestions=0', '203.0.113.10')->assertOk();
        $this->assertSame(['captcha_required', 'rate_limited'], DB::table('whois_lookups')->whereIn('result', ['captcha_required', 'rate_limited'])->orderBy('result')->distinct()->pluck('result')->all());
    }

    public function test_panel_tool_and_usage_list_permissions(): void
    {
        $this->web('domain=ocupado.pe&suggestions=0')->assertOk();
        DB::table('domains')->insert(['id' => $id = (string) Str::uuid(), 'organization_id' => $this->org, 'name' => 'ocupado.pe', 'tld' => 'pe', 'holder' => 'customer', 'customer_id' => $this->rucCustomer, 'status' => 'active']);

        $this->actAs($this->makeUser(['support'], mfa: true));
        $this->getJson('/api/v1/admin/whois?domain=ocupado.pe')->assertOk()->assertJsonPath('data.0.managed.id', $id)->assertJsonPath('data.0.whois.dnssec', false)->assertJsonPath('data.0.protocol', 'whois');
        $this->getJson('/api/v1/admin/whois-lookups?filter[result]=registered')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.domain_name', 'ocupado.pe');

        // Ventas consulta para vender, pero no ve el uso de la web ni de quién es el dominio.
        $this->actAs($this->makeUser(['sales'], mfa: true));
        $this->getJson('/api/v1/admin/whois?domain=ocupado.pe')->assertOk()->assertJsonPath('data.0.managed', null)->assertJsonPath('data.0.price.register_minor', 6900);
        $this->assertProblem($this->getJson('/api/v1/admin/whois-lookups'), 403, 'forbidden');
        $this->actAs($this->makeUser(['finance'], mfa: true));
        $this->assertProblem($this->getJson('/api/v1/admin/whois?domain=ocupado.pe'), 403, 'forbidden');
        $this->assertSame(1, DB::table('whois_lookups')->count(), 'las consultas del panel no cuentan como visitas');
    }

    public function test_purge_respects_retention(): void
    {
        $this->web('domain=viejo.pe&suggestions=0')->assertOk();
        $this->travel(31)->days();
        app()->call([new PurgeWhoisLookups, 'handle']);
        $this->assertSame(1, DB::table('whois_lookups')->count(), 'sin ajuste no se borra nada');
        DB::table('settings')->insert(['id' => Str::uuid(), 'organization_id' => $this->org, 'key' => 'web_connector.whois.retention_days', 'scope_type' => 'global', 'value' => '30']);
        Cache::flush();
        app()->forgetInstance(\App\Shared\Settings\SettingsReader::class);
        app()->call([new PurgeWhoisLookups, 'handle']);
        $this->assertSame(0, DB::table('whois_lookups')->count());
    }

    public function test_text_variants(): void
    {
        foreach (['NOT FOUND' => 'available', "Status: free\n" => 'available', "Domain Status: reserved\n" => 'reserved', "Please contact the registry\n" => 'unknown', '' => 'unknown', "Domain: x.pe\n" => 'registered'] as $text => $status) {
            $this->assertSame($status, WhoisText::status((string) $text, 'x.pe'), (string) $text);
        }
        $this->assertNull(WhoisText::date('pronto'));
        $this->assertSame('2026-02-03', WhoisText::date('03-Feb-2026'));
    }
}
