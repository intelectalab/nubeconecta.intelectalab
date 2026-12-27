<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Services\Totp;
use App\Modules\Tenancy\Actions\TransitionTenantAccount;
use App\Modules\Tenancy\Jobs\ExportTenantData;
use App\Modules\Tenancy\Jobs\Lifecycle\PurgeClosedTenants;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;
use ZipArchive;

/** Offboarding del inquilino (RN-TEN-010, Tramo 3): exportación al cancelar y purga al cerrar. */
final class TenantOffboardingTest extends IdentityTestCase
{
    private const NOW = '2026-12-19 10:00:00';

    private const SECRET_VALUE = 'SUPER-SECRET-VALUE-9f3a';

    private string $operatorOrg;

    protected function setUp(): void
    {
        parent::setUp();
        // El export escribe en el disco de hub.files.disk (que en algún entorno es s3); fijarlo a
        // 'local' y simularlo mantiene la prueba determinista y sin tocar almacenamiento real.
        config(['hub.files.disk' => 'local']);
        Storage::fake('local');
        Carbon::setTestNow(self::NOW);
        $this->operatorOrg = (string) Organization::query()->where('is_operator', true)->value('id');
        app(CurrentOrganization::class)->set($this->operatorOrg);
        SaasPlan::query()->create(['code' => 'off', 'name' => 'OFF', 'price_minor' => 1000, 'currency' => 'PEN', 'status' => 'active']);
        $this->resetContext();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function resetContext(): void
    {
        app(CurrentOrganization::class)->set(null);
        $this->app->forgetScopedInstances();
    }

    /** @return array{0:string,1:User,2:string} id de cuenta, admin del inquilino, id de su organización */
    private function tenant(string $slug): array
    {
        app(CurrentOrganization::class)->set($this->operatorOrg);
        $r = app(TenantProvisioner::class)->create([
            'name' => ucfirst($slug), 'slug' => $slug, 'admin_name' => 'Admin', 'admin_email' => "a@{$slug}.test",
        ]);
        $this->resetContext();
        $admin = $r['admin'];
        $admin->forceFill(['must_change_password' => false, 'mfa_secret' => Totp::generateSecret(), 'mfa_method' => 'totp', 'mfa_enabled_at' => now()])->save();
        $orgId = (string) $admin->organization_id;
        $id = (string) DB::table('tenant_accounts')->where('tenant_organization_id', $orgId)->value('id');

        return [$id, $admin->refresh(), $orgId];
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        app(CurrentOrganization::class)->set((string) $user->organization_id);
        $this->actingAs($user);
    }

    /** Datos del inquilino: operativos (purgables) y fiscales/legales (se conservan). */
    private function seedTenantData(User $admin, string $orgId, bool $withLegal): array
    {
        $ids = [];
        DB::table('kb_categories')->insert(['organization_id' => $orgId, 'name' => 'Ayuda', 'slug' => 'ayuda-'.Str::random(5)]);
        DB::table('support_macros')->insert(['organization_id' => $orgId, 'title' => 'Saludo', 'body' => 'Hola']);
        DB::table('secrets')->insert([
            'organization_id' => $orgId, 'kind' => 'other', 'name' => 'Clave', 'owner_type' => 'customer', 'owner_id' => (string) Str::uuid(),
            'ciphertext' => DB::raw("'".self::SECRET_VALUE."'::bytea"), 'nonce' => DB::raw("'n0nce'::bytea"), 'key_version' => 1,
        ]);
        if (! $withLegal) {
            return $ids;
        }

        $this->actAs($admin);
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad Tenant SAC', 'tax_id' => '20000000085'])->assertCreated()->json('data.id');
        $brand = $this->postJson('/api/v1/admin/brands', ['code' => 'tn', 'name' => 'TN', 'portal_domain' => 'tn.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
        $customer = $this->postJson('/api/v1/admin/customers', ['type' => 'company', 'legal_name' => 'Cliente del Tenant SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20100070970', 'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $brand])->assertCreated()->json('data.id');
        $complaint = $this->postJson('/api/v1/admin/complaints', [
            'brand_id' => $brand, 'complaint_type' => 'claim',
            'consumer_name' => 'Juan Consumidor', 'consumer_document_type' => 'dni', 'consumer_document_number' => '45678901',
            'consumer_address' => 'Av. Siempre Viva 123', 'consumer_email' => 'juan@consumidor.test',
            'service_description' => 'Plan', 'detail' => 'Detalle', 'consumer_request' => 'Pedido', 'response_days' => 15,
        ])->assertCreated()->json('data.id');
        $invoice = (string) Str::uuid();
        DB::table('invoices')->insert([
            'id' => $invoice, 'organization_id' => $orgId, 'legal_entity_id' => $entity, 'brand_id' => $brand, 'customer_id' => $customer,
            'type' => 'invoice', 'status' => 'issued', 'series' => 'F001', 'number' => 1, 'currency' => 'PEN',
            'issue_date' => '2026-12-01', 'issued_at' => now(), 'subtotal_minor' => 1000, 'total_minor' => 1000, 'balance_minor' => 1000,
        ]);
        $this->resetContext();

        return ['customer' => $customer, 'complaint' => $complaint, 'invoice' => $invoice];
    }

    private function account(string $id): TenantAccount
    {
        return TenantAccount::query()->withoutGlobalScope('organization')->findOrFail($id);
    }

    private function transition(string $id, string $to, string $reason = 'prueba'): void
    {
        app(TransitionTenantAccount::class)($this->account($id), $to, ['reason' => $reason, 'actor_type' => 'system']);
    }

    /** @return array<string,mixed> contenido del .zip de exportación: nombre => texto */
    private function zipEntries(string $accountId): array
    {
        $file = DB::table('files')->where('id', DB::table('tenant_accounts')->where('id', $accountId)->value('data_export_file_id'))->first();
        $this->assertNotNull($file);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk($file->disk)->path($file->path)) === true);
        $out = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $out[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();

        return $out;
    }

    private function purge(): int
    {
        return app(PurgeClosedTenants::class)->handle(app(AuditLogger::class));
    }

    private function closeDue(string $id): void
    {
        $this->transition($id, 'cancelled');
        $this->transition($id, 'closed');
        DB::table('tenant_accounts')->where('id', $id)->update(['data_purge_after' => now()->subDay()->toDateString()]);
    }

    // ---- Exportación -------------------------------------------------------------------

    public function test_cancelling_generates_a_private_export_in_the_operator_org_without_secret_values(): void
    {
        [$id, $admin, $orgId] = $this->tenant('exp-a');
        $this->seedTenantData($admin, $orgId, true);

        $this->transition($id, 'cancelled');

        $account = DB::table('tenant_accounts')->where('id', $id)->first();
        $this->assertNotNull($account->data_export_file_id);
        $file = DB::table('files')->where('id', $account->data_export_file_id)->first();
        $this->assertSame($this->operatorOrg, $file->organization_id);   // vive en la operadora, no en el inquilino
        $this->assertSame('internal', $file->visibility);
        $this->assertSame('application/zip', $file->mime_type);
        $this->assertSame(now()->addDays(30)->toDateString(), (string) $file->retention_until);
        Storage::disk('local')->assertExists($file->path);

        $entries = $this->zipEntries($id);
        $this->assertArrayHasKey('manifest.json', $entries);
        $this->assertArrayHasKey('customers.json', $entries);
        $this->assertArrayHasKey('invoices.json', $entries);
        $this->assertArrayHasKey('complaints.json', $entries);
        $this->assertArrayHasKey('users.json', $entries);
        $this->assertArrayHasKey('kb_categories.json', $entries);
        $this->assertStringContainsString('Cliente del Tenant SAC', $entries['customers.json']);

        // RN-VLT-004: ni la tabla de secretos, ni su valor, ni hashes de contraseña en ninguna parte.
        $this->assertArrayNotHasKey('secrets.json', $entries);
        $this->assertArrayNotHasKey('secret_access_logs.json', $entries);
        foreach ($entries as $name => $content) {
            $this->assertStringNotContainsString(self::SECRET_VALUE, (string) $content, $name);
        }
        $users = json_decode($entries['users.json'], true);
        $this->assertNotEmpty($users);
        foreach ($users as $u) {
            $this->assertArrayNotHasKey('password_hash', $u);
            $this->assertArrayNotHasKey('mfa_secret', $u);
        }
        $this->assertDatabaseHas('audit_events', ['organization_id' => $this->operatorOrg, 'action' => 'tenant.data_exported', 'entity_id' => $id]);
    }

    public function test_export_only_contains_the_tenants_own_rows_and_is_idempotent(): void
    {
        [$a, $adminA, $orgA] = $this->tenant('exp-iso-a');
        [$b, $adminB, $orgB] = $this->tenant('exp-iso-b');
        $this->seedTenantData($adminA, $orgA, false);
        $this->seedTenantData($adminB, $orgB, false);
        DB::table('support_macros')->where('organization_id', $orgB)->update(['title' => 'SOLO-DE-B']);

        $this->transition($a, 'cancelled');
        $this->assertStringNotContainsString('SOLO-DE-B', $this->zipEntries($a)['support_macros.json']);
        $this->assertNull(DB::table('tenant_accounts')->where('id', $b)->value('data_export_file_id'));

        $first = DB::table('tenant_accounts')->where('id', $a)->value('data_export_file_id');
        (new ExportTenantData($a))->handle(app(AuditLogger::class), app(\App\Shared\Settings\SettingsReader::class));
        $this->assertSame($first, DB::table('tenant_accounts')->where('id', $a)->value('data_export_file_id'));
        $this->assertSame(1, DB::table('files')->where('mime_type', 'application/zip')->count());
    }

    public function test_active_account_is_not_exported(): void
    {
        [$id] = $this->tenant('exp-active');
        (new ExportTenantData($id))->handle(app(AuditLogger::class), app(\App\Shared\Settings\SettingsReader::class));
        $this->assertNull(DB::table('tenant_accounts')->where('id', $id)->value('data_export_file_id'));
    }

    // ---- Descarga ----------------------------------------------------------------------

    public function test_tenant_downloads_export_within_window_and_not_after_or_when_not_cancelled(): void
    {
        [$id, $admin, $orgId] = $this->tenant('dl-a');
        $this->seedTenantData($admin, $orgId, false);

        // Sin cancelar: no hay exportación.
        $this->actAs($admin);
        $this->getJson('/api/v1/admin/tenancy/my-subscription/data-export')->assertNotFound();

        $this->transition($id, 'cancelled');
        $this->resetContext();

        $this->actAs($admin);
        $res = $this->get('/api/v1/admin/tenancy/my-subscription/data-export');
        $res->assertOk();
        $this->assertSame('application/zip', $res->headers->get('Content-Type'));
        $this->assertDatabaseHas('audit_events', ['action' => 'tenant.data_export_downloaded', 'entity_id' => $id]);

        // Fuera de la ventana (30 días): vencida.
        Carbon::setTestNow(Carbon::parse(self::NOW)->addDays(31));
        $this->actAs($admin);
        $this->getJson('/api/v1/admin/tenancy/my-subscription/data-export')->assertStatus(410);
    }

    public function test_another_tenant_cannot_download_someone_elses_export(): void
    {
        [$a, $adminA, $orgA] = $this->tenant('dl-iso-a');
        [$b, $adminB] = $this->tenant('dl-iso-b');
        $this->transition($a, 'cancelled');
        $this->resetContext();

        // B no está cancelada: no ve nada, y nunca el archivo de A.
        $this->actAs($adminB);
        $this->getJson('/api/v1/admin/tenancy/my-subscription/data-export')->assertNotFound();
    }

    // ---- Purga -------------------------------------------------------------------------

    public function test_purge_deletes_operational_data_but_keeps_invoices_and_complaints(): void
    {
        [$id, $admin, $orgId] = $this->tenant('purge-a');
        $kept = $this->seedTenantData($admin, $orgId, true);
        $this->closeDue($id);

        $this->assertSame(1, $this->purge());

        $account = DB::table('tenant_accounts')->where('id', $id)->first();
        $this->assertNotNull($account->data_purged_at);
        $this->assertSame('closed', $account->status);
        // Operativo: desaparece.
        $this->assertSame(0, DB::table('kb_categories')->where('organization_id', $orgId)->count());
        $this->assertSame(0, DB::table('support_macros')->where('organization_id', $orgId)->count());
        // Fiscal y legal: sigue.
        $this->assertDatabaseHas('invoices', ['id' => $kept['invoice']]);
        $this->assertDatabaseHas('complaints', ['id' => $kept['complaint']]);
        $this->assertDatabaseHas('customers', ['id' => $kept['customer']]);
        $this->assertDatabaseHas('audit_events', ['organization_id' => $this->operatorOrg, 'action' => 'tenant.data_purged', 'entity_id' => $id]);
    }

    public function test_purge_skips_not_yet_due_and_already_purged_and_is_idempotent(): void
    {
        [$due, $adminD, $orgD] = $this->tenant('purge-due');
        [$future, $adminF, $orgF] = $this->tenant('purge-future');
        $this->seedTenantData($adminD, $orgD, false);
        $this->seedTenantData($adminF, $orgF, false);

        $this->closeDue($due);
        $this->transition($future, 'cancelled');
        $this->transition($future, 'closed');   // data_purge_after = hoy + 30 días

        $this->assertSame(1, $this->purge());
        $this->assertNull(DB::table('tenant_accounts')->where('id', $future)->value('data_purged_at'));
        $this->assertSame(1, DB::table('support_macros')->where('organization_id', $orgF)->count());

        // Segunda corrida: nada que hacer; vuelve a sembrar en la ya purgada y no se toca.
        $purgedAt = DB::table('tenant_accounts')->where('id', $due)->value('data_purged_at');
        DB::table('support_macros')->insert(['organization_id' => $orgD, 'title' => 'Nuevo', 'body' => 'x']);
        $this->assertSame(0, $this->purge());
        $this->assertSame($purgedAt, DB::table('tenant_accounts')->where('id', $due)->value('data_purged_at'));
        $this->assertSame(1, DB::table('support_macros')->where('organization_id', $orgD)->count());
        $this->assertSame(1, DB::table('audit_events')->where('action', 'tenant.data_purged')->where('entity_id', $due)->count());
    }

    public function test_purging_one_tenant_does_not_touch_another_tenants_data(): void
    {
        [$a, $adminA, $orgA] = $this->tenant('purge-iso-a');
        [$b, $adminB, $orgB] = $this->tenant('purge-iso-b');
        $this->seedTenantData($adminA, $orgA, false);
        $this->seedTenantData($adminB, $orgB, false);
        $this->closeDue($a);

        $this->purge();

        $this->assertSame(0, DB::table('support_macros')->where('organization_id', $orgA)->count());
        $this->assertSame(1, DB::table('support_macros')->where('organization_id', $orgB)->count());
        $this->assertSame(1, DB::table('kb_categories')->where('organization_id', $orgB)->count());
        $this->assertSame(1, DB::table('secrets')->where('organization_id', $orgB)->count());
    }

    public function test_purge_never_touches_secrets_or_users_of_the_tenant(): void
    {
        [$id, $admin, $orgId] = $this->tenant('purge-keep');
        $this->seedTenantData($admin, $orgId, false);
        $this->closeDue($id);
        $this->purge();

        $this->assertSame(1, DB::table('secrets')->where('organization_id', $orgId)->count());
        $this->assertSame(1, DB::table('users')->where('organization_id', $orgId)->where('id', $admin->id)->count());
    }

    public function test_purge_list_is_foreign_key_safe_and_excludes_fiscal_and_legal_tables(): void
    {
        $list = PurgeClosedTenants::PURGE_TABLES;
        foreach (['invoices', 'invoice_items', 'einvoice_submissions', 'document_series', 'complaints', 'complaint_responses',
            'complaint_deletions', 'payments', 'audit_events', 'secrets', 'users', 'customers'] as $protected) {
            $this->assertNotContains($protected, $list);
        }
        // Ninguna tabla fuera de la lista referencia a una de la lista (la purga no puede romper una FK).
        $refs = DB::select("select conrelid::regclass::text as child, confrelid::regclass::text as parent from pg_constraint where contype = 'f'");
        foreach ($refs as $r) {
            if (in_array($r->parent, $list, true) && $r->child !== $r->parent) {
                $this->assertContains($r->child, $list, "{$r->child} referencia a {$r->parent}, que se purga");
                $this->assertLessThan(array_search($r->parent, $list, true), array_search($r->child, $list, true), "{$r->child} debe borrarse antes que {$r->parent}");
            }
        }
        foreach ($list as $t) {
            $this->assertTrue(DB::getSchemaBuilder()->hasColumn($t, 'organization_id'), $t);
        }
    }
}
