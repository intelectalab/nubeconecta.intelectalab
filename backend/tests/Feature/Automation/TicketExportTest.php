<?php

declare(strict_types=1);

namespace Tests\Feature\Automation;

use App\Models\User;
use App\Modules\Automation\Actions\TransitionExport;
use App\Modules\Automation\Jobs\PurgeExpiredExports;
use App\Modules\Automation\Jobs\RunExport;
use App\Modules\Automation\Models\Export;
use App\Modules\Files\Models\File;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Models\Role;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketMessage;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Motor de exportaciones asíncronas (AUT, tabla `exports`) con el reporte `tickets`:
 * encolado, CSV generado, enlace firmado, permisos y aislamiento por organización.
 */
final class TicketExportTest extends IdentityTestCase
{
    private string $disk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disk = (string) config('hub.files.disk', 'local');
        Storage::fake($this->disk);
        $this->setSetting('security.mfa.required_for_staff', false);
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        app(CurrentOrganization::class)->set((string) $user->organization_id);
        $this->actingAs($user);
    }

    private function ticket(string $subject, array $attributes = []): Ticket
    {
        return Ticket::query()->create($attributes + [
            'number' => 'TIC-'.Str::upper(Str::random(8)), 'subject' => $subject, 'channel' => 'internal',
        ]);
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        $user = $this->makeUser();
        $role = new Role;
        $role->forceFill([
            'organization_id' => $user->organization_id, 'code' => 'custom_'.Str::lower(Str::random(8)),
            'name' => 'Rol de prueba', 'audience' => 'staff', 'is_system' => false,
        ])->save();
        $role->syncPermissionIds(DB::table('permissions')->whereIn('code', $permissions)->pluck('id')->all());
        $user->roles()->attach($role->id, ['organization_id' => $user->organization_id]);

        return $user->refresh();
    }

    private function csv(string $exportId): string
    {
        $export = Export::query()->findOrFail($exportId);
        $file = File::query()->findOrFail($export->file_id);

        return (string) Storage::disk($file->disk)->get($file->path);
    }

    /** @return list<list<string>> filas sin el BOM */
    private function rows(string $csv): array
    {
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, ltrim($csv, "\xEF\xBB\xBF"));
        rewind($handle);
        $rows = [];
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    public function test_ticket_export_is_queued_and_audited(): void
    {
        Queue::fake();
        $this->actAs($this->makeUser(['support']));

        $response = $this->postJson('/api/v1/admin/tickets/exports', ['format' => 'csv', 'filters' => ['priority' => 'high']])
            ->assertStatus(202)
            ->assertJsonPath('data.report', 'tickets')
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.filters.priority', 'high');

        Queue::assertPushed(RunExport::class, 1);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'export.created')->where('entity_id', $response->json('data.id'))->count());
    }

    public function test_generic_create_returns_201(): void
    {
        Queue::fake();
        $this->actAs($this->makeUser(['admin'], mfa: true));

        $this->postJson('/api/v1/admin/exports', ['report' => 'tickets', 'format' => 'csv'])
            ->assertCreated()->assertJsonPath('data.status', 'queued');
    }

    public function test_job_generates_filtered_csv_without_sensitive_fields_and_show_gives_signed_link(): void
    {
        $user = $this->makeUser(['support']);
        $this->actAs($user);
        $high = $this->ticket('=HYPERLINK("http://mal.example")', ['priority' => 'high', 'department' => 'support', 'assignee_id' => $user->id, 'custom' => ['clave' => 'VALOR-PERSONALIZADO']]);
        TicketMessage::query()->create(['ticket_id' => $high->id, 'author_type' => 'staff', 'channel' => 'internal', 'body' => 'Nota interna confidencial', 'is_internal' => true]);
        $this->ticket('Prioridad baja', ['priority' => 'low']);

        // Cola `sync` en pruebas: el job corre al despachar.
        $id = $this->postJson('/api/v1/admin/tickets/exports', ['format' => 'csv', 'filters' => ['priority' => 'high']])
            ->assertStatus(202)->json('data.id');

        $export = Export::query()->findOrFail($id);
        $this->assertSame('completed', $export->status);
        $this->assertNotNull($export->file_id);
        $this->assertTrue($export->expires_at->isFuture());

        $csv = $this->csv($id);
        $rows = $this->rows($csv);
        $this->assertSame(['Número', 'Asunto', 'Estado', 'Prioridad', 'Tipo', 'Departamento', 'Marca', 'Cliente', 'Asignado', 'Creado', 'Resuelto'], $rows[0]);
        $this->assertCount(2, $rows);
        $this->assertSame($high->number, $rows[1][0]);
        $this->assertSame('\'=HYPERLINK("http://mal.example")', $rows[1][1]);
        $this->assertSame('Alta', $rows[1][3]);
        $this->assertSame($user->name, $rows[1][8]);
        $this->assertStringNotContainsString('Nota interna confidencial', $csv);
        $this->assertStringNotContainsString('VALOR-PERSONALIZADO', $csv);
        $this->assertStringNotContainsString('Prioridad baja', $csv);

        $show = $this->getJson("/api/v1/admin/exports/{$id}")->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertNotEmpty($show->json('data.temporary_url'));
    }

    public function test_expired_export_has_no_link(): void
    {
        $this->actAs($this->makeUser(['support']));
        $id = $this->postJson('/api/v1/admin/tickets/exports', ['format' => 'csv'])->assertStatus(202)->json('data.id');

        $this->travel(2)->days();

        $this->getJson("/api/v1/admin/exports/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'expired')->assertJsonMissingPath('data.temporary_url');
    }

    public function test_purge_expired_exports_marks_expired_and_deletes_the_file(): void
    {
        $this->actAs($this->makeUser(['support']));
        $this->ticket('Uno');
        $id = $this->postJson('/api/v1/admin/tickets/exports', ['format' => 'csv'])->assertStatus(202)->json('data.id');
        $export = Export::query()->findOrFail($id);
        $this->assertSame('completed', $export->status);
        $file = File::query()->findOrFail($export->file_id);
        $this->assertTrue(Storage::disk($this->disk)->exists($file->path));

        $this->travel(2)->days();
        (new PurgeExpiredExports)->handle(app(CurrentOrganization::class), app(TransitionExport::class));

        $export->refresh();
        $this->assertSame('expired', $export->status);
        $this->assertNull($export->file_id);
        $this->assertFalse(Storage::disk($this->disk)->exists($file->path));
        $this->assertSoftDeleted('files', ['id' => $file->id]);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'export.expired')->where('entity_id', $id)->count());
    }

    public function test_purge_leaves_vigent_exports_untouched(): void
    {
        $this->actAs($this->makeUser(['support']));
        $this->ticket('Uno');
        $id = $this->postJson('/api/v1/admin/tickets/exports', ['format' => 'csv'])->assertStatus(202)->json('data.id');

        (new PurgeExpiredExports)->handle(app(CurrentOrganization::class), app(TransitionExport::class));

        $export = Export::query()->findOrFail($id);
        $this->assertSame('completed', $export->status);
        $this->assertNotNull($export->file_id);
        $this->assertTrue(Storage::disk($this->disk)->exists(File::query()->findOrFail($export->file_id)->path));
    }

    public function test_row_limit_fails_the_export_instead_of_truncating(): void
    {
        $this->actAs($this->makeUser(['support']));
        $this->ticket('Uno');
        $this->ticket('Dos');
        $this->setSetting('automation.export.max_rows', 1);

        $id = $this->postJson('/api/v1/admin/tickets/exports', ['format' => 'csv'])->assertStatus(202)->json('data.id');

        $export = Export::query()->findOrFail($id);
        $this->assertSame('failed', $export->status);
        $this->assertNull($export->file_id);
        $this->assertStringContainsString('1 filas', (string) $export->error);
    }

    public function test_entity_export_permission_is_required(): void
    {
        $this->actAs($this->userWithPermissions(['automation.export.create', 'automation.export.view']));

        $this->assertProblem($this->postJson('/api/v1/admin/exports', ['report' => 'tickets', 'format' => 'csv']), 403, 'forbidden');
        $this->assertProblem($this->postJson('/api/v1/admin/tickets/exports', ['format' => 'csv']), 403, 'forbidden');
        $this->assertSame(0, Export::query()->count());
    }

    public function test_generic_create_requires_export_create(): void
    {
        $this->actAs($this->userWithPermissions(['helpdesk.ticket.export']));

        $this->assertProblem($this->postJson('/api/v1/admin/exports', ['report' => 'tickets', 'format' => 'csv']), 403, 'forbidden');
    }

    public function test_unsupported_report_format_and_filters_are_rejected(): void
    {
        $this->actAs($this->makeUser(['admin'], mfa: true));

        $this->assertProblem($this->postJson('/api/v1/admin/exports', ['report' => 'invoices', 'format' => 'csv']), 422, 'validation_failed');
        $this->assertProblem($this->postJson('/api/v1/admin/tickets/exports', ['format' => 'xlsx']), 422, 'validation_failed');
        $this->assertProblem($this->postJson('/api/v1/admin/tickets/exports', ['format' => 'pdf']), 422, 'validation_failed');
        $this->assertProblem($this->postJson('/api/v1/admin/tickets/exports', ['format' => 'csv', 'filters' => ['prioridad' => 'high']]), 422, 'validation_failed');
        $this->assertProblem($this->postJson('/api/v1/admin/tickets/exports', ['format' => 'csv', 'filters' => ['customer_id' => 'no-es-uuid']]), 422, 'validation_failed');
        $this->assertSame(0, Export::query()->count());
    }

    public function test_list_shows_only_own_exports(): void
    {
        $first = $this->makeUser(['support']);
        $second = $this->makeUser(['support']);
        $this->actAs($first);
        $mine = $this->postJson('/api/v1/admin/tickets/exports', ['format' => 'csv'])->json('data.id');

        $this->getJson('/api/v1/admin/exports')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine)
            ->assertJsonStructure(['data', 'meta' => ['next_cursor', 'page_size'], 'links']);

        $this->actAs($second);
        $this->getJson('/api/v1/admin/exports')->assertOk()->assertJsonCount(0, 'data');
        $this->assertProblem($this->getJson("/api/v1/admin/exports/{$mine}"), 404, 'not_found');
    }

    public function test_exports_and_rows_are_isolated_by_organization(): void
    {
        $admin = $this->makeUser(['admin'], mfa: true);
        $this->actAs($admin);
        $this->ticket('Ticket propio');

        $other = Organization::query()->create(['name' => 'Inquilino B', 'slug' => 'inq-b-exp', 'country' => 'PE']);
        (new IdentitySeeder)->seedRolesFor($other->id);
        app(CurrentOrganization::class)->set($other->id);
        $this->setSettingFor($other->id, 'security.mfa.required_for_staff', false);
        $foreigner = $this->makeUser(['admin'], mfa: true);
        $this->assertSame($other->id, $foreigner->organization_id);
        $this->actAs($foreigner);
        $this->ticket('Ticket del inquilino B');
        $foreignExport = $this->postJson('/api/v1/admin/tickets/exports', ['format' => 'csv'])->assertStatus(202)->json('data.id');
        $foreignCsv = $this->csv($foreignExport);
        $this->assertStringContainsString('Ticket del inquilino B', $foreignCsv);
        $this->assertStringNotContainsString('Ticket propio', $foreignCsv);

        $this->actAs($admin);
        $this->getJson('/api/v1/admin/exports')->assertOk()->assertJsonCount(0, 'data');
        $this->assertProblem($this->getJson("/api/v1/admin/exports/{$foreignExport}"), 404, 'not_found');
    }

    private function setSettingFor(string $organizationId, string $key, mixed $value): void
    {
        DB::table('settings')->insert(['organization_id' => $organizationId, 'key' => $key, 'scope_type' => 'global', 'value' => json_encode($value)]);
        $this->app->forgetScopedInstances();
        app(CurrentOrganization::class)->set($organizationId);
    }
}
