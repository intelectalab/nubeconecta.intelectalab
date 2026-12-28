<?php

declare(strict_types=1);

namespace Tests\Feature\Monitoring;

use App\Modules\Monitoring\Connectors\CpanelBackupConnector;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Conector real de respaldos cPanel/WHM (historia 546): capacidades según
 * configuración, lectura de copias por el paso a UAPI, disparo gateado y fallo
 * cerrado (nunca lanza, nunca inventa éxito).
 */
final class CpanelBackupConnectorTest extends TestCase
{
    private function connector(array $over = []): CpanelBackupConnector
    {
        return new CpanelBackupConnector(array_merge(
            ['host' => 'nodo1.ejemplo.pe', 'username' => 'root', 'token' => 'TK', 'verify_tls' => false, 'timeout' => 5],
            $over,
        ));
    }

    public function test_capabilities_reflect_configuration_and_trigger_flag(): void
    {
        $this->assertSame([], (new CpanelBackupConnector([]))->capabilities());
        $this->assertSame(['list'], $this->connector()->capabilities());
        $this->assertSame(['list', 'trigger'], $this->connector(['allow_trigger' => true])->capabilities());
    }

    public function test_list_backups_parses_uapi_response_and_targets_the_user(): void
    {
        Http::fake(['nodo1.ejemplo.pe:2087/*' => Http::response(['result' => ['status' => 1, 'data' => [
            ['backup_id' => 'bk-1', 'localtime' => '2026-12-20 03:00:00', 'size' => 1048576, 'file' => '/backup/bk-1.tar.gz'],
            ['backup_id' => 'bk-2', 'time' => 1766000000, 'size' => 2048],
            ['file' => ''], // sin id ni fecha → se omite
        ]]])]);

        $result = $this->connector()->listBackups('cliente1');

        $this->assertTrue($result['ok']);
        $this->assertCount(2, $result['backups']);
        $this->assertSame('bk-1', $result['backups'][0]['external_id']);
        $this->assertSame('succeeded', $result['backups'][0]['status']);
        $this->assertSame(1048576, $result['backups'][0]['size_bytes']);
        $this->assertStringContainsString('2026-12-20', $result['backups'][0]['started_at']);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'cpanel_jsonapi_user=cliente1') && str_contains($req->url(), 'list_backups'));
    }

    public function test_list_backups_fails_closed_when_unconfigured_or_unreachable(): void
    {
        $this->assertFalse((new CpanelBackupConnector([]))->listBackups('x')['ok']);

        Http::fake(fn () => throw new ConnectionException('nodo caído'));
        $this->assertFalse($this->connector()->listBackups('x')['ok']);
    }

    public function test_list_backups_fails_when_api_reports_logical_error(): void
    {
        Http::fake(['nodo1.ejemplo.pe:2087/*' => Http::response(['result' => ['status' => 0, 'errors' => ['Acceso denegado'], 'data' => null]])]);
        $this->assertFalse($this->connector()->listBackups('cliente1')['ok']);
    }

    public function test_trigger_backup_returns_id_when_accepted_and_fails_when_rejected(): void
    {
        Http::fake(['nodo1.ejemplo.pe:2087/*' => Http::response(['result' => ['status' => 1, 'data' => []]])]);
        $ok = $this->connector(['allow_trigger' => true])->triggerBackup('cliente1');
        $this->assertTrue($ok['ok']);
        $this->assertNotEmpty($ok['external_id']);
        $this->assertNotEmpty($ok['started_at']);

        // Factory nueva: los stubs de Http::fake se acumulan (gana el primero).
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['nodo1.ejemplo.pe:2087/*' => Http::response(['result' => ['status' => 0, 'errors' => ['no']]])]);
        $this->assertFalse($this->connector(['allow_trigger' => true])->triggerBackup('cliente1')['ok']);
    }
}
