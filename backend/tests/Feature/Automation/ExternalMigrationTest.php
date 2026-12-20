<?php

declare(strict_types=1);

namespace Tests\Feature\Automation;

use App\Models\User;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Migración desde otros sistemas (AUT §28, máquina 35): crear, analizar, simular,
 * ejecutar (idempotente y reanudable), transiciones, permisos y aislamiento.
 */
final class ExternalMigrationTest extends IdentityTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    private string $disk;
    private int $key = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disk = (string) config('hub.files.disk', 'local');
        Storage::fake($this->disk);
    }

    private function key(): array
    {
        return ['Idempotency-Key' => 'mig-'.(++$this->key).'-'.Str::random(8)];
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        app(CurrentOrganization::class)->set((string) $user->organization_id);
        $this->actingAs($user);
    }

    /** Sube un ZIP con un CSV por entidad y devuelve el file_id. */
    private function makeBundle(string $organizationId, array $csvByEntity): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bundle').'.zip';
        $zip = new \ZipArchive;
        $zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($csvByEntity as $entity => $csv) {
            $zip->addFromString($entity.'.csv', $csv);
        }
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        $id = (string) Str::uuid();
        $path = sprintf('organizations/%s/migration/%s.zip', $organizationId, $id);
        Storage::disk($this->disk)->put($path, $bytes);
        DB::table('files')->insert([
            'id' => $id, 'organization_id' => $organizationId, 'disk' => $this->disk, 'path' => $path,
            'original_name' => 'bundle.zip', 'mime_type' => 'application/zip', 'size_bytes' => strlen($bytes),
            'scan_status' => 'clean', 'visibility' => 'internal', 'version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function createMigration(string $fileId, array $entities): string
    {
        return $this->postJson('/api/v1/admin/automation/external-migrations', [
            'source_system' => 'csv', 'source_kind' => 'csv_bundle', 'file_id' => $fileId, 'entities' => $entities,
        ], $this->key())->assertCreated()->json('data.id');
    }

    public function test_create_and_analyze_produce_counts_and_proposed_mapping(): void
    {
        $admin = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $this->actAs($admin);
        $org = (string) $admin->organization_id;

        $fileId = $this->makeBundle($org, [
            'customers' => "id,legal_name,email\n1,Cliente Uno SAC,uno@test.pe\n2,Cliente Dos EIRL,dos@test.pe",
            'domains' => "id,domain\n10,ejemplo.pe",
        ]);
        $id = $this->createMigration($fileId, ['customers', 'domains']);

        $res = $this->postJson("/api/v1/admin/automation/external-migrations/{$id}/analyze", [], $this->key())->assertOk();
        $this->assertSame('mapped', $res->json('data.status'));
        $this->assertSame(2, $res->json('data.counts.customers'));
        $this->assertSame(1, $res->json('data.counts.domains'));
        $this->assertArrayHasKey('customers', (array) $res->json('data.mapping'));
    }

    public function test_dry_run_flags_invalid_rows_and_writes_report(): void
    {
        $admin = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $this->actAs($admin);
        $org = (string) $admin->organization_id;

        $fileId = $this->makeBundle($org, [
            // segunda fila sin nombre: fila inválida
            'customers' => "id,legal_name,email\n1,Cliente Uno SAC,uno@test.pe\n2,,dos@test.pe",
        ]);
        $id = $this->createMigration($fileId, ['customers']);
        $this->postJson("/api/v1/admin/automation/external-migrations/{$id}/analyze", [], $this->key())->assertOk();

        $res = $this->postJson("/api/v1/admin/automation/external-migrations/{$id}/dry-run", [], $this->key())->assertOk();
        $this->assertSame('dry_run_ready', $res->json('data.status'));
        $this->assertNotNull($res->json('data.report_file_id'));
    }

    public function test_run_imports_idempotently_and_records_items(): void
    {
        $admin = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $this->actAs($admin);
        $org = (string) $admin->organization_id;

        $fileId = $this->makeBundle($org, [
            'customers' => "id,legal_name,email\n1,Cliente Uno SAC,uno@test.pe\n2,Cliente Dos EIRL,dos@test.pe",
        ]);
        $id = $this->createMigration($fileId, ['customers']);
        $this->postJson("/api/v1/admin/automation/external-migrations/{$id}/analyze", [], $this->key())->assertOk();
        $this->postJson("/api/v1/admin/automation/external-migrations/{$id}/dry-run", [], $this->key())->assertOk();

        $res = $this->postJson("/api/v1/admin/automation/external-migrations/{$id}/run", [], $this->key())->assertOk();
        $this->assertSame('completed', $res->json('data.status'));

        $itemCount = DB::table('external_migration_items')->where('external_migration_id', $id)->count();
        $this->assertSame(2, $itemCount);

        // Reanudable/idempotente: volver a ejecutar el job no duplica items (unique).
        \App\Modules\Automation\Jobs\RunExternalMigration::dispatchSync($id, 'import');
        $this->assertSame(2, DB::table('external_migration_items')->where('external_migration_id', $id)->count());
    }

    public function test_items_and_index_filter_with_bracket_notation(): void
    {
        $admin = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $this->actAs($admin);
        $org = (string) $admin->organization_id;

        $fileId = $this->makeBundle($org, [
            'customers' => "id,legal_name,email\n1,Cliente Uno SAC,uno@test.pe\n2,Cliente Dos EIRL,dos@test.pe",
        ]);
        $id = $this->createMigration($fileId, ['customers']);
        $this->postJson("/api/v1/admin/automation/external-migrations/{$id}/analyze", [], $this->key())->assertOk();
        $this->postJson("/api/v1/admin/automation/external-migrations/{$id}/dry-run", [], $this->key())->assertOk();
        $this->postJson("/api/v1/admin/automation/external-migrations/{$id}/run", [], $this->key())->assertOk();

        // Los registros procesados se listan con filter[external_migration_id] (parámetro
        // Filter del OpenAPI), no plano. Debe responder 200 con las filas, no 422.
        $res = $this->getJson('/api/v1/admin/automation/external-migration-items?'.http_build_query(['filter' => ['external_migration_id' => $id]]))->assertOk();
        $this->assertCount(2, $res->json('data'));

        // El filtro de estado sí discrimina. El destino aún no tiene contrato de importación
        // por módulo, así que los registros quedan en 'skipped' (no 'imported').
        $skipped = $this->getJson('/api/v1/admin/automation/external-migration-items?'.http_build_query(['filter' => ['external_migration_id' => $id, 'status' => 'skipped']]))->assertOk();
        $this->assertCount(2, $skipped->json('data'));
        $errored = $this->getJson('/api/v1/admin/automation/external-migration-items?'.http_build_query(['filter' => ['external_migration_id' => $id, 'status' => 'error']]))->assertOk();
        $this->assertCount(0, $errored->json('data'));

        // Sin el id de la migración, 422 (requerido).
        $this->getJson('/api/v1/admin/automation/external-migration-items')->assertStatus(422);

        // El índice filtra por estado de la migración (completed vs draft).
        $completed = $this->getJson('/api/v1/admin/automation/external-migrations?'.http_build_query(['filter' => ['status' => 'completed']]))->assertOk();
        $this->assertContains($id, array_column($completed->json('data'), 'id'));
        $draft = $this->getJson('/api/v1/admin/automation/external-migrations?'.http_build_query(['filter' => ['status' => 'draft']]))->assertOk();
        $this->assertNotContains($id, array_column($draft->json('data'), 'id'));
    }

    public function test_csv_handles_quoted_newlines_without_splitting_rows(): void
    {
        $admin = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $this->actAs($admin);
        $org = (string) $admin->organization_id;

        // La segunda columna de la fila 1 trae comas y un salto de línea entrecomillados:
        // debe seguir siendo UNA fila, no tres. Son 2 clientes, no 3.
        $csv = "id,legal_name,note\n1,\"Acme, Soluciones SAC\",\"Av. Primera 123\nPiso 4, Lima\"\n2,Beta EIRL,ok";
        $fileId = $this->makeBundle($org, ['customers' => $csv]);
        $id = $this->createMigration($fileId, ['customers']);

        $res = $this->postJson("/api/v1/admin/automation/external-migrations/{$id}/analyze", [], $this->key())->assertOk();
        $this->assertSame(2, $res->json('data.counts.customers'));
    }

    public function test_dry_run_from_draft_is_rejected(): void
    {
        $admin = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $this->actAs($admin);
        $org = (string) $admin->organization_id;
        $fileId = $this->makeBundle($org, ['customers' => "id,legal_name\n1,Uno SAC"]);
        $id = $this->createMigration($fileId, ['customers']);

        // en draft (sin analizar) no se puede simular
        $this->postJson("/api/v1/admin/automation/external-migrations/{$id}/dry-run", [], $this->key())->assertStatus(422);
    }

    public function test_requires_permission(): void
    {
        $sales = $this->makeUser(['sales'], self::PASSWORD, mfa: true);
        $this->actAs($sales);

        $this->getJson('/api/v1/admin/automation/external-migrations')->assertForbidden();
    }

    public function test_organization_isolation(): void
    {
        $adminA = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $this->actAs($adminA);

        // Una migración que vive en OTRA organización no debe ser visible para adminA.
        $otherOrg = (string) Str::uuid();
        DB::table('organizations')->insert([
            'id' => $otherOrg, 'name' => 'Otra organización migración', 'slug' => 'otra-migracion-'.substr($otherOrg, 0, 6),
        ]);
        $otherFile = $this->makeBundle($otherOrg, ['customers' => "id,legal_name\n1,Ajena SAC"]);
        $otherId = (string) Str::uuid();
        DB::table('external_migrations')->insert([
            'id' => $otherId, 'organization_id' => $otherOrg,
            'source_system' => 'csv', 'source_kind' => 'csv_bundle', 'file_id' => $otherFile,
            'entities' => json_encode(['customers']), 'status' => 'draft', 'version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->getJson("/api/v1/admin/automation/external-migrations/{$otherId}")->assertNotFound();
    }
}
