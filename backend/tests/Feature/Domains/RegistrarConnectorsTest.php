<?php

declare(strict_types=1);

namespace Tests\Feature\Domains;

use App\Modules\Domains\Connectors\NamecheapConnector;
use App\Modules\Domains\Connectors\NameSiloConnector;
use App\Modules\Domains\Connectors\RegistrarConnectorFactory;
use App\Modules\Domains\Connectors\UnconfiguredRegistrarConnector;
use App\Modules\Domains\Contracts\RegistrarGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Conectores de registrador contra respuestas XML/JSON GRABADAS (Http::fake, sin
 * red), según exige M-DOM §13. Cubre parseo, que las credenciales no se filtran y
 * que lo no configurado / sin API falla sin tocar la red.
 */
final class RegistrarConnectorsTest extends TestCase
{
    private function namecheap(array $over = []): NamecheapConnector
    {
        return new NamecheapConnector($over + [
            'api_user' => 'ncuser', 'api_key' => 'NC-SECRET-KEY', 'username' => 'ncuser', 'client_ip' => '1.2.3.4',
            'sandbox' => true, 'timeout' => 5,
        ]);
    }

    private function namesilo(array $over = []): NameSiloConnector
    {
        return new NameSiloConnector($over + ['key' => 'NS-SECRET-KEY', 'sandbox' => true, 'timeout' => 5]);
    }

    // ---------- Namecheap ----------

    public function test_namecheap_check_parses_availability_and_sends_credentials(): void
    {
        Http::fake(['api.sandbox.namecheap.com/*' => Http::response(
            '<?xml version="1.0" encoding="UTF-8"?>'
            .'<ApiResponse Status="OK" xmlns="http://api.namecheap.com/xml.response">'
            .'<CommandResponse><DomainCheckResult Domain="ejemplo.com" Available="true" IsPremiumName="false"/>'
            .'</CommandResponse></ApiResponse>',
            200,
            ['Content-Type' => 'application/xml'],
        )]);

        $result = $this->namecheap()->checkAvailability('ejemplo.com');

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['available']);
        $this->assertFalse($result['premium']);
        Http::assertSent(fn (Request $r) => $r['Command'] === 'namecheap.domains.check'
            && $r['ApiUser'] === 'ncuser' && $r['ClientIp'] === '1.2.3.4' && $r['DomainList'] === 'ejemplo.com');
    }

    public function test_namecheap_get_info_parses_expiry_and_nameservers(): void
    {
        Http::fake(['*' => Http::response(
            '<ApiResponse Status="OK" xmlns="http://api.namecheap.com/xml.response"><CommandResponse>'
            .'<DomainGetInfoResult DomainName="ejemplo.com" IsLocked="true">'
            .'<DnsDetails><Nameserver>ns1.test.com</Nameserver><Nameserver>ns2.test.com</Nameserver></DnsDetails>'
            .'<DomainDetails><ExpiredDate>06/15/2027</ExpiredDate></DomainDetails>'
            .'</DomainGetInfoResult></CommandResponse></ApiResponse>',
        )]);

        $result = $this->namecheap()->getDomain('ejemplo.com');

        $this->assertTrue($result['ok']);
        $this->assertSame('2027-06-15', $result['expires_at']);
        $this->assertTrue($result['locked']);
        $this->assertSame(['ns1.test.com', 'ns2.test.com'], $result['nameservers']);
    }

    public function test_namecheap_error_status_returns_ok_false_without_leaking_key(): void
    {
        Http::fake(['*' => Http::response(
            '<ApiResponse Status="ERROR" xmlns="http://api.namecheap.com/xml.response">'
            .'<Errors><Error Number="1011150">Parameter not provided</Error></Errors></ApiResponse>',
        )]);

        $result = $this->namecheap()->renew('ejemplo.com', 1, 'idem-1');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Parameter not provided', $result['error']);
        $this->assertStringNotContainsString('NC-SECRET-KEY', json_encode($result));
    }

    public function test_namecheap_set_nameservers_splits_sld_tld(): void
    {
        Http::fake(['*' => Http::response('<ApiResponse Status="OK" xmlns="http://api.namecheap.com/xml.response"><CommandResponse/></ApiResponse>')]);

        $result = $this->namecheap()->setNameservers('ejemplo.com.pe', ['ns1.a.com', 'ns2.a.com'], 'idem-2');

        $this->assertTrue($result['ok']);
        Http::assertSent(fn (Request $r) => $r['Command'] === 'namecheap.domains.dns.setCustom'
            && $r['SLD'] === 'ejemplo' && $r['TLD'] === 'com.pe' && $r['Nameservers'] === 'ns1.a.com,ns2.a.com');
    }

    // ---------- NameSilo ----------

    public function test_namesilo_check_parses_available_and_hides_key_in_logs(): void
    {
        Http::fake(['sandbox.namesilo.com/*' => Http::response([
            'reply' => ['code' => 300, 'detail' => 'success', 'available' => ['domain' => 'ejemplo.com']],
        ])]);

        $result = $this->namesilo()->checkAvailability('ejemplo.com');

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['available']);
        // La clave viaja en la query (así es la API), pero no vuelve en la respuesta normalizada.
        $this->assertStringNotContainsString('NS-SECRET-KEY', json_encode($result));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/checkRegisterAvailability')
            && $r['type'] === 'json' && $r['key'] === 'NS-SECRET-KEY' && $r['domains'] === 'ejemplo.com');
    }

    public function test_namesilo_check_reports_unavailable(): void
    {
        Http::fake(['*' => Http::response([
            'reply' => ['code' => 300, 'unavailable' => ['domain' => 'ejemplo.com']],
        ])]);

        $result = $this->namesilo()->checkAvailability('ejemplo.com');

        $this->assertTrue($result['ok']);
        $this->assertFalse($result['available']);
    }

    public function test_namesilo_get_info_parses_expiry_lock_and_nameservers(): void
    {
        Http::fake(['*' => Http::response([
            'reply' => [
                'code' => 300, 'expires' => '2027-03-01', 'locked' => 'Yes',
                'nameservers' => ['nameserver' => ['ns1.namesilo.com', 'ns2.namesilo.com']],
            ],
        ])]);

        $result = $this->namesilo()->getDomain('ejemplo.com');

        $this->assertTrue($result['ok']);
        $this->assertSame('2027-03-01', $result['expires_at']);
        $this->assertTrue($result['locked']);
        $this->assertSame(['ns1.namesilo.com', 'ns2.namesilo.com'], $result['nameservers']);
    }

    public function test_namesilo_error_code_returns_ok_false(): void
    {
        Http::fake(['*' => Http::response(['reply' => ['code' => 280, 'detail' => 'invalid domain']])]);

        $result = $this->namesilo()->renew('ejemplo.com', 1, 'idem-3');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('invalid domain', $result['error']);
    }

    public function test_namesilo_set_nameservers_numbers_params(): void
    {
        Http::fake(['*' => Http::response(['reply' => ['code' => 300]])]);

        $result = $this->namesilo()->setNameservers('ejemplo.com', ['ns1.a.com', 'ns2.a.com'], 'idem-4');

        $this->assertTrue($result['ok']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/changeNameServers')
            && $r['ns1'] === 'ns1.a.com' && $r['ns2'] === 'ns2.a.com');
    }

    // ---------- Factory + modo manual ----------

    public function test_factory_resolves_connectors_and_falls_back_to_manual(): void
    {
        $factory = new RegistrarConnectorFactory;

        $this->assertInstanceOf(NamecheapConnector::class, $factory->for('namecheap', ['api_user' => 'u', 'api_key' => 'k', 'username' => 'u', 'client_ip' => '1.1.1.1']));
        $this->assertInstanceOf(NameSiloConnector::class, $factory->for('NameSilo', ['key' => 'k']));
        $this->assertInstanceOf(UnconfiguredRegistrarConnector::class, $factory->for('polodomains'));
        $this->assertTrue($factory->supports('namecheap'));
        $this->assertFalse($factory->supports('polodomains'));
    }

    public function test_unconfigured_and_manual_fail_without_network(): void
    {
        Http::fake();

        $polo = new UnconfiguredRegistrarConnector('polodomains');
        $this->assertFalse($polo->isConfigured());
        $this->assertSame([], $polo->capabilities());
        $this->assertFalse($polo->checkAvailability('x.com')['ok']);
        $this->assertFalse($polo->renew('x.com', 1, 'k')['ok']);

        $this->assertFalse($this->namecheap(['api_key' => ''])->isConfigured());
        $this->assertFalse($this->namecheap(['api_key' => ''])->listDomains()['ok']);
        $this->assertFalse($this->namesilo(['key' => ''])->isConfigured());
        $this->assertFalse($this->namesilo(['key' => ''])->checkAvailability('x.com')['ok']);

        Http::assertNothingSent();
    }

    public function test_connectors_implement_contract(): void
    {
        $this->assertInstanceOf(RegistrarGateway::class, $this->namecheap());
        $this->assertInstanceOf(RegistrarGateway::class, $this->namesilo());
    }
}
