<?php

declare(strict_types=1);

namespace Tests\Feature\Monitoring;

use App\Models\User;
use App\Modules\Identity\Services\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Respaldos automáticos: cuentas de herramienta (monitoring.backup_tool_account.*),
 * sincronización por API (conector simulado) y disparo bajo demanda. Comprueba la
 * alternativa manual (tarea asistida), la idempotencia y el aislamiento por org.
 */
final class BackupSyncTest extends IdentityTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    private User $admin;

    private string $org;

    private string $nodeResource;

    private string $nodeId;

    private string $providerAccount;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.provisioning.backup.driver' => 'simulated', 'hub.provisioning.backup.simulate_points' => 5]);
        $this->admin = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $this->actingAs($this->admin);
        $this->org = (string) DB::table('organizations')->value('id');

        $this->nodeResource = (string) Str::uuid();
        DB::table('resources')->insert(['id' => $this->nodeResource, 'organization_id' => $this->org, 'type' => 'hosting_node', 'name' => 'Nodo WHM 1', 'status' => 'active']);
        $this->nodeId = (string) Str::uuid();
        DB::table('hosting_nodes')->insert(['id' => $this->nodeId, 'organization_id' => $this->org, 'resource_id' => $this->nodeResource, 'kind' => 'reseller', 'panel' => 'whm', 'hostname' => 'nodo1.ejemplo.pe', 'status' => 'active']);

        // Credencial de la Bóveda que la cuenta de herramienta exige al habilitar la API
        // (el conector simulado no la usa, pero el CHECK de la tabla la requiere).
        $providerId = (string) Str::uuid();
        DB::table('providers')->insert(['id' => $providerId, 'organization_id' => $this->org, 'code' => 'jetbackup-demo', 'name' => 'JetBackup demo', 'type' => 'hosting', 'status' => 'active']);
        $this->providerAccount = (string) Str::uuid();
        DB::table('provider_accounts')->insert(['id' => $this->providerAccount, 'organization_id' => $this->org, 'provider_id' => $providerId, 'label' => 'Respaldos nodo 1', 'owner' => 'company', 'status' => 'active']);
    }

    private function toolAccount(bool $apiEnabled = true, ?string $providerAccountId = null, string $tool = 'cpanel_backup'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/admin/backup-tool-accounts', [
            'hosting_node_id' => $this->nodeId, 'tool' => $tool, 'api_enabled' => $apiEnabled,
            'provider_account_id' => $providerAccountId, 'capabilities' => ['list', 'trigger'],
        ]);
    }

    private function policy(?string $resourceId = null, string $name = 'Respaldo diario nodo 1'): array
    {
        return $this->postJson('/api/v1/admin/backup-policies', [
            'resource_id' => $resourceId ?? $this->nodeResource, 'name' => $name, 'frequency' => 'daily', 'retention_days' => 14,
        ])->assertCreated()->json('data');
    }

    public function test_tool_account_requires_credential_to_enable_api(): void
    {
        // Habilitar la API sin credencial de la Bóveda → 422 (espejo del CHECK de la tabla).
        $this->assertProblem($this->toolAccount(apiEnabled: true), 422, 'validation_failed');
        // Sin API sí se crea (modo asistido).
        $this->toolAccount(apiEnabled: false)->assertCreated()->assertJsonPath('data.api_enabled', false);
        // Con API y credencial de la Bóveda, se crea habilitada (otra herramienta: la clave única es (org,nodo,tool)).
        $this->toolAccount(apiEnabled: true, providerAccountId: $this->providerAccount, tool: 'jetbackup')
            ->assertCreated()->assertJsonPath('data.api_enabled', true)->assertJsonPath('data.tool', 'jetbackup');
    }

    public function test_sync_reads_backups_and_is_idempotent(): void
    {
        $account = $this->makeApiAccount();
        $this->policy();

        $first = $this->postJson("/api/v1/admin/backup-tool-accounts/{$account}/sync")->assertOk()->json('data');
        $this->assertSame(5, $first['synced']);
        $this->assertSame(5, $first['created']);
        $this->assertSame(5, DB::table('backup_runs')->where('backup_tool_account_id', $account)->count());

        // Segunda corrida: mismos puntos, 0 nuevos (idempotente por external_id).
        $second = $this->postJson("/api/v1/admin/backup-tool-accounts/{$account}/sync")->assertOk()->json('data');
        $this->assertSame(0, $second['created']);
        $this->assertSame(5, DB::table('backup_runs')->where('backup_tool_account_id', $account)->count());

        // Las corridas automáticas quedan ligadas a la cuenta y con external_id (no manuales).
        $run = DB::table('backup_runs')->where('backup_tool_account_id', $account)->first();
        $this->assertNotNull($run->external_id);
        $this->assertSame($this->org, $run->organization_id);
        // Las capacidades se refrescan desde la herramienta (solo lectura) y queda bitácora en sync_runs.
        $this->assertEqualsCanonicalizing(['list', 'trigger'], json_decode((string) DB::table('backup_tool_accounts')->where('id', $account)->value('capabilities'), true));
        $this->assertSame(2, DB::table('sync_runs')->where('kind', 'backups')->count());
        $this->assertNull(app(\App\Shared\Audit\AuditLogger::class)->verify());
    }

    public function test_live_connector_reads_real_backups_and_reconciles_idempotently(): void
    {
        config(['hub.provisioning.backup.driver' => 'live']);
        // Credencial de la Bóveda de la cuenta de proveedor (host/usuario/token del nodo), nunca de .env.
        app(\App\Modules\Vault\Services\VaultService::class)->storeConnectorCredentials(
            'provider_account', $this->providerAccount, 'whm', 'Respaldo nodo 1',
            ['host' => 'nodo1.ejemplo.pe', 'username' => 'root', 'token' => 'TK'],
        );
        // Cuenta cPanel con username: es el objetivo del respaldo.
        $acctResource = (string) Str::uuid();
        DB::table('resources')->insert(['id' => $acctResource, 'organization_id' => $this->org, 'type' => 'hosting_account', 'name' => 'cuenta cliente', 'status' => 'active']);
        DB::table('hosting_accounts')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->org, 'hosting_node_id' => $this->nodeId,
            'resource_id' => $acctResource, 'username' => 'clienteabc', 'primary_domain' => 'clienteabc.pe', 'status' => 'active',
        ]);
        $account = $this->makeApiAccount();
        $this->policy($acctResource, 'Respaldo cuenta cliente');

        Http::fake(['nodo1.ejemplo.pe:2087/*' => Http::response(['result' => ['status' => 1, 'data' => [
            ['backup_id' => 'bk-1', 'localtime' => '2026-12-20 03:00:00', 'size' => 1024, 'file' => '/backup/clienteabc/bk-1'],
            ['backup_id' => 'bk-2', 'localtime' => '2026-12-21 03:00:00', 'size' => 2048, 'file' => '/backup/clienteabc/bk-2'],
        ]]])]);

        $first = $this->postJson("/api/v1/admin/backup-tool-accounts/{$account}/sync")->assertOk()->json('data');
        $this->assertSame(2, $first['created']);
        $this->assertSame(2, DB::table('backup_runs')->where('backup_tool_account_id', $account)->count());

        // Idempotente por (cuenta, external_id): re-sincronizar no duplica.
        $second = $this->postJson("/api/v1/admin/backup-tool-accounts/{$account}/sync")->assertOk()->json('data');
        $this->assertSame(0, $second['created']);
        $this->assertSame(2, DB::table('backup_runs')->where('backup_tool_account_id', $account)->count());

        // Sin allow_trigger, el conector real solo declara 'list'.
        $this->assertEqualsCanonicalizing(['list'], json_decode((string) DB::table('backup_tool_accounts')->where('id', $account)->value('capabilities'), true));
        Http::assertSent(fn ($req) => str_contains($req->url(), 'cpanel_jsonapi_user=clienteabc'));
    }

    public function test_sync_does_nothing_without_api(): void
    {
        $account = (string) DB::table('backup_tool_accounts')->insertGetId([
            'id' => (string) Str::uuid(), 'organization_id' => $this->org, 'hosting_node_id' => $this->nodeId,
            'tool' => 'cpanel_backup', 'api_enabled' => false, 'capabilities' => '[]', 'status' => 'active', 'version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->policy();
        $r = $this->postJson("/api/v1/admin/backup-tool-accounts/{$account}/sync")->assertOk()->json('data');
        $this->assertSame(0, $r['synced']);
        $this->assertSame(0, DB::table('backup_runs')->count());
    }

    public function test_sync_matches_hosting_account_username_as_target(): void
    {
        $account = $this->makeApiAccount();
        $acctResource = (string) Str::uuid();
        DB::table('resources')->insert(['id' => $acctResource, 'organization_id' => $this->org, 'type' => 'hosting_account', 'name' => 'cuenta cliente', 'status' => 'active']);
        DB::table('hosting_accounts')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->org, 'hosting_node_id' => $this->nodeId,
            'resource_id' => $acctResource, 'username' => 'clienteabc', 'primary_domain' => 'clienteabc.pe', 'status' => 'active',
        ]);
        $this->policy($acctResource, 'Respaldo cuenta cliente');

        $this->postJson("/api/v1/admin/backup-tool-accounts/{$account}/sync")->assertOk();
        // El objetivo (username) aparece en la ubicación del punto simulado.
        $this->assertTrue(DB::table('backup_runs')->where('location', 'like', '%clienteabc%')->exists());
    }

    public function test_trigger_backup_now_creates_running_run(): void
    {
        $this->makeApiAccount();
        $policy = $this->policy();
        $this->loginWithMfa($this->admin); // ejecuta en el servidor → mfa.recent
        $this->postJson("/api/v1/admin/backup-policies/{$policy['id']}/backup-now")
            ->assertCreated()->assertJsonPath('data.status', 'running')->assertJsonPath('data.policy.name', 'Respaldo diario nodo 1');
        $this->assertNotNull(DB::table('backup_runs')->where('status', 'running')->value('external_id'));
    }

    public function test_trigger_falls_back_to_assisted_task_without_api(): void
    {
        config(['hub.provisioning.backup.driver' => 'manual']); // sin API → asistido
        $this->makeApiAccount();
        $policy = $this->policy();
        $this->loginWithMfa($this->admin);
        $res = $this->postJson("/api/v1/admin/backup-policies/{$policy['id']}/backup-now");
        $res->assertStatus(202)->assertJsonPath('data.mode', 'assisted');
        $this->assertNotNull($res->json('data.task_id'));
        $this->assertSame(0, DB::table('backup_runs')->count()); // nada corrió
    }

    public function test_requires_permission(): void
    {
        $this->actingAs($this->makeUser(['sales'], mfa: true));
        $this->assertProblem($this->getJson('/api/v1/admin/backup-tool-accounts'), 403, 'forbidden');
    }

    private function loginWithMfa(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $this->postJson('/api/v1/auth/mfa/verify', ['method' => 'totp', 'code' => Totp::code($user->mfa_secret)])->assertOk();
    }

    /** Crea una cuenta con API habilitada y su credencial (el conector simulado no la usa). */
    private function makeApiAccount(): string
    {
        $id = (string) Str::uuid();
        DB::table('backup_tool_accounts')->insert([
            'id' => $id, 'organization_id' => $this->org, 'hosting_node_id' => $this->nodeId,
            'tool' => 'cpanel_backup', 'api_enabled' => true, 'provider_account_id' => $this->providerAccount,
            'capabilities' => json_encode(['list', 'trigger']), 'status' => 'active', 'version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }
}
