<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Connectors\S3ObjectStorageConnector;
use App\Modules\Inventory\Contracts\ObjectStorageGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Conector de almacenamiento de objetos S3-compatible (historia 526): capacidades,
 * firma SigV4 (REST, con x-amz-content-sha256), listado y creación de buckets,
 * clave limitada por la API nativa de B2, medición de uso (ListObjectsV2) y fallo
 * cerrado. Solo con Http::fake: no toca ningún proveedor real.
 */
final class S3ObjectStorageConnectorTest extends TestCase
{
    private function connector(array $over = []): S3ObjectStorageConnector
    {
        return new S3ObjectStorageConnector(array_merge([
            'endpoint' => 'https://s3.us-west-004.test', 'region' => 'us-west-004',
            'access_key_id' => 'KEY123', 'secret_access_key' => 'appkey', 'verify_tls' => false, 'timeout' => 5,
        ], $over));
    }

    private function listXml(): string
    {
        return <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <ListAllMyBucketsResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/">
          <Owner><ID>o1</ID></Owner>
          <Buckets>
            <Bucket><Name>respaldos</Name><CreationDate>2026-01-01T00:00:00.000Z</CreationDate></Bucket>
            <Bucket><Name>media</Name><CreationDate>2026-02-01T00:00:00.000Z</CreationDate></Bucket>
          </Buckets>
        </ListAllMyBucketsResult>
        XML;
    }

    public function test_capabilities_require_full_configuration(): void
    {
        $this->assertSame([], (new S3ObjectStorageConnector([]))->capabilities());
        $this->assertSame([], (new S3ObjectStorageConnector(['access_key_id' => 'x', 'secret_access_key' => 'y', 'region' => 'r']))->capabilities()); // falta endpoint
        $this->assertSame([ObjectStorageGateway::CAP_LIST, ObjectStorageGateway::CAP_CREATE, ObjectStorageGateway::CAP_USAGE], $this->connector()->capabilities());
    }

    public function test_list_buckets_parses_xml_and_signs_sigv4(): void
    {
        Http::fake(['s3.us-west-004.test/*' => Http::response($this->listXml(), 200, ['Content-Type' => 'application/xml'])]);

        $r = $this->connector()->listBuckets();

        $this->assertTrue($r['ok']);
        $this->assertCount(2, $r['buckets']);
        $this->assertSame('respaldos', $r['buckets'][0]['external_id']);
        $this->assertSame('respaldos', $r['buckets'][0]['name']);
        $this->assertSame('us-west-004', $r['buckets'][0]['region']);

        Http::assertSent(function ($req) {
            $auth = $req->header('Authorization')[0] ?? '';

            return $req->method() === 'GET'
                && (bool) preg_match('#^AWS4-HMAC-SHA256 Credential=KEY123/\d{8}/us-west-004/s3/aws4_request, SignedHeaders=host;x-amz-content-sha256;x-amz-date, Signature=[0-9a-f]{64}$#', $auth)
                && ($req->header('X-Amz-Content-Sha256')[0] ?? '') !== '';
        });
    }

    public function test_create_bucket_puts_with_location_constraint(): void
    {
        Http::fake(['s3.us-west-004.test/*' => Http::response('', 200)]);

        $r = $this->connector()->createBucket('nuevo-bucket');

        $this->assertTrue($r['ok']);
        $this->assertSame('nuevo-bucket', $r['external_id']);
        Http::assertSent(function ($req) {
            return $req->method() === 'PUT'
                && str_ends_with($req->url(), '/nuevo-bucket')
                && str_contains((string) $req->body(), '<LocationConstraint>us-west-004</LocationConstraint>');
        });
    }

    public function test_scoped_key_not_advertised_outside_backblaze(): void
    {
        $caps = $this->connector()->capabilities();
        $this->assertNotContains(ObjectStorageGateway::CAP_CREATE_KEY, $caps);
        $this->assertFalse($this->connector()->createScopedKey('respaldos', 'svc')['ok']);
    }

    public function test_bucket_usage_aggregates_paginated_list_objects_v2(): void
    {
        $page1 = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <ListBucketResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/">
          <Name>respaldos</Name>
          <IsTruncated>true</IsTruncated>
          <NextContinuationToken>TOK+2/a=</NextContinuationToken>
          <Contents><Key>a.bin</Key><Size>100</Size></Contents>
          <Contents><Key>b.bin</Key><Size>250</Size></Contents>
        </ListBucketResult>
        XML;
        $page2 = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <ListBucketResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/">
          <Name>respaldos</Name>
          <IsTruncated>false</IsTruncated>
          <Contents><Key>c.bin</Key><Size>650</Size></Contents>
        </ListBucketResult>
        XML;
        Http::fake(['s3.us-west-004.test/*' => Http::sequence()
            ->push($page1, 200, ['Content-Type' => 'application/xml'])
            ->push($page2, 200, ['Content-Type' => 'application/xml']),
        ]);

        $r = $this->connector()->bucketUsage('respaldos');

        $this->assertTrue($r['ok']);
        $this->assertSame(1000, $r['used_bytes']);
        $this->assertSame(3, $r['object_count']);
        // La segunda página llevó el token de continuación en la cadena de consulta firmada.
        Http::assertSent(fn ($req) => str_contains($req->url(), 'continuation-token=TOK%2B2%2Fa%3D'));
    }

    public function test_backblaze_advertises_scoped_key_and_creates_it_natively(): void
    {
        $b2 = $this->connector(['endpoint' => 'https://s3.us-west-004.backblazeb2.com']);
        $this->assertContains(ObjectStorageGateway::CAP_CREATE_KEY, $b2->capabilities());

        Http::fake([
            'api.backblazeb2.com/b2api/v2/b2_authorize_account' => Http::response(['authorizationToken' => 'authtok', 'apiUrl' => 'https://api005.backblazeb2.com', 'accountId' => 'acct1']),
            'api005.backblazeb2.com/b2api/v2/b2_list_buckets' => Http::response(['buckets' => [['bucketId' => 'bkt1', 'bucketName' => 'respaldos']]]),
            'api005.backblazeb2.com/b2api/v2/b2_create_key' => Http::response(['applicationKeyId' => 'K005abc', 'applicationKey' => 'SECRETO', 'keyName' => 'svc-abc']),
        ]);

        $r = $b2->createScopedKey('respaldos', 'svc-abc');

        $this->assertTrue($r['ok']);
        $this->assertSame('K005abc', $r['key_id']);
        $this->assertSame('SECRETO', $r['secret']);
        // La clave se emitió limitada al bucketId encontrado.
        Http::assertSent(fn ($req) => str_ends_with($req->url(), 'b2_create_key') && ($req->data()['bucketId'] ?? '') === 'bkt1');
    }

    public function test_fails_closed_when_unconfigured_unreachable_or_rejected(): void
    {
        $this->assertFalse((new S3ObjectStorageConnector([]))->listBuckets()['ok']);
        $this->assertFalse((new S3ObjectStorageConnector([]))->createBucket('x')['ok']);

        Http::fake(fn () => throw new ConnectionException('red caída'));
        $this->assertFalse($this->connector()->listBuckets()['ok']);

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['s3.us-west-004.test/*' => Http::response('<Error><Code>AccessDenied</Code><Message>no</Message></Error>', 403)]);
        $r = $this->connector()->listBuckets();
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('AccessDenied', $r['error']);
    }
}
