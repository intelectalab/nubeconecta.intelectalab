<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Connectors\AwsEc2Connector;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Conector AWS EC2 (historia 525): capacidades según configuración, firma SigV4
 * bien formada, parseo del XML del Query API a la forma del sincronizador,
 * creación/consulta y fallo cerrado (nunca lanza). Solo con Http::fake: no toca
 * la API real.
 */
final class AwsEc2ConnectorTest extends TestCase
{
    private function connector(array $over = []): AwsEc2Connector
    {
        return new AwsEc2Connector(array_merge([
            'endpoint' => 'https://ec2.aws.test', 'region' => 'us-east-1',
            'access_key_id' => 'AKIAEXAMPLE', 'secret_access_key' => 'secretkey', 'verify_tls' => false, 'timeout' => 5,
        ], $over));
    }

    private function describeXml(): string
    {
        return <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <DescribeInstancesResponse xmlns="http://ec2.amazonaws.com/doc/2016-11-15/">
          <reservationSet>
            <item>
              <instancesSet>
                <item>
                  <instanceId>i-111</instanceId>
                  <instanceType>t3.micro</instanceType>
                  <placement><availabilityZone>us-east-1a</availabilityZone></placement>
                  <instanceState><name>running</name></instanceState>
                  <privateIpAddress>10.0.0.5</privateIpAddress>
                  <ipAddress>54.1.2.3</ipAddress>
                  <platformDetails>Linux/UNIX</platformDetails>
                  <tagSet><item><key>Name</key><value>web-1</value></item></tagSet>
                </item>
                <item>
                  <instanceId>i-222</instanceId>
                  <instanceType>t3.small</instanceType>
                  <instanceState><name>stopped</name></instanceState>
                </item>
              </instancesSet>
            </item>
          </reservationSet>
        </DescribeInstancesResponse>
        XML;
    }

    public function test_capabilities_require_credentials(): void
    {
        $this->assertSame([], (new AwsEc2Connector([]))->capabilities());
        $this->assertSame([], (new AwsEc2Connector(['access_key_id' => 'x', 'secret_access_key' => 'y']))->capabilities()); // falta region
        $this->assertSame(['create', 'status', 'list_instances'], $this->connector()->capabilities());
    }

    public function test_list_instances_parses_xml_to_the_common_shape_and_signs_sigv4(): void
    {
        Http::fake(['ec2.aws.test' => Http::response($this->describeXml(), 200, ['Content-Type' => 'text/xml'])]);

        $r = $this->connector()->listInstances();

        $this->assertTrue($r['ok']);
        $this->assertCount(2, $r['instances']);
        $first = $r['instances'][0];
        $this->assertSame('i-111', $first['instanceId']);
        $this->assertSame('web-1', $first['displayName']); // de la etiqueta Name
        $this->assertSame('active', $first['status']);
        $this->assertSame('us-east-1a', $first['region']);
        $this->assertSame('t3.micro', $first['productId']);
        $this->assertSame('54.1.2.3', $first['ipConfig']['v4']['ip']); // IP pública
        $this->assertSame('stopped', $r['instances'][1]['status']);
        $this->assertSame('i-222', $r['instances'][1]['displayName']); // sin etiqueta → el id

        // La firma SigV4 va bien formada: credencial con alcance ec2/aws4_request y firma hex de 64.
        Http::assertSent(function ($req) {
            $auth = $req->header('Authorization')[0] ?? '';

            return $req->method() === 'POST'
                && (bool) preg_match('#^AWS4-HMAC-SHA256 Credential=AKIAEXAMPLE/\d{8}/us-east-1/ec2/aws4_request, SignedHeaders=content-type;host;x-amz-date, Signature=[0-9a-f]{64}$#', $auth)
                && ($req->header('X-Amz-Date')[0] ?? '') !== '';
        });
    }

    public function test_run_instance_sends_cloud_init_and_returns_id(): void
    {
        Http::fake(['ec2.aws.test' => Http::response(
            '<RunInstancesResponse xmlns="http://ec2.amazonaws.com/doc/2016-11-15/"><instancesSet><item><instanceId>i-999</instanceId></item></instancesSet></RunInstancesResponse>',
            200, ['Content-Type' => 'text/xml'],
        )]);

        $r = $this->connector()->runInstance(['image' => 'ami-abc', 'type' => 't3.micro', 'name' => 'nc-abc', 'user_data' => "#cloud-config\nchpasswd: {}\n"]);

        $this->assertTrue($r['ok']);
        $this->assertSame('i-999', $r['external_id']);
        Http::assertSent(function ($req) {
            $body = urldecode((string) $req->body());

            return str_contains($body, 'Action=RunInstances')
                && str_contains($body, 'ImageId=ami-abc')
                && str_contains($body, 'UserData='.base64_encode("#cloud-config\nchpasswd: {}\n"));
        });
    }

    public function test_describe_instance_returns_status_and_ip(): void
    {
        Http::fake(['ec2.aws.test' => Http::response($this->describeXml(), 200, ['Content-Type' => 'text/xml'])]);

        $r = $this->connector()->describeInstance('i-111');

        $this->assertTrue($r['ok']);
        $this->assertSame('running', $r['status']);
        $this->assertSame('54.1.2.3', $r['ipv4']);
    }

    public function test_fails_closed_when_unconfigured_unreachable_or_rejected(): void
    {
        $this->assertFalse((new AwsEc2Connector([]))->listInstances()['ok']);
        $this->assertFalse((new AwsEc2Connector([]))->runInstance(['image' => 'x', 'type' => 'y'])['ok']);

        Http::fake(fn () => throw new ConnectionException('red caída'));
        $this->assertFalse($this->connector()->listInstances()['ok']);

        // Factory nueva: los stubs de Http::fake se acumulan (gana el primero).
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['ec2.aws.test' => Http::response(
            '<Response><Errors><Error><Code>AuthFailure</Code><Message>No autorizado</Message></Error></Errors></Response>',
            401, ['Content-Type' => 'text/xml'],
        )]);
        $test = $this->connector()->testConnection();
        $this->assertFalse($test['ok']);
        $this->assertStringContainsString('AuthFailure', $test['error']);
    }

    public function test_test_connection_counts_instances(): void
    {
        Http::fake(['ec2.aws.test' => Http::response($this->describeXml(), 200, ['Content-Type' => 'text/xml'])]);

        $r = $this->connector()->testConnection();

        $this->assertTrue($r['ok']);
        $this->assertSame(2, $r['count']);
        $this->assertContains('list_instances', $r['capabilities']);
    }
}
