<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\LegalEntity;
use App\Modules\Settings\Models\BusinessHour;
use App\Modules\Support\Models\SlaPolicy;
use App\Modules\Support\Models\SlaTarget;
use App\Modules\Support\Models\Ticket;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Services\TenantBillingService;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Organization\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Soporte de NubeConecta al proveedor (historia 517, RN-TEN-017 a RN-TEN-021).
 */
final class TenantSupportTicketTest extends IdentityTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    private User $operator;
    private string $operatorOrg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operator = $this->makeUser(['superadmin'], self::PASSWORD, mfa: true);
        $this->operatorOrg = (string) $this->operator->organization_id;

        // Horario hábil + política SLA global del operador (para los vencimientos).
        app(CurrentOrganization::class)->set($this->operatorOrg);

        // La respuesta automática (historia 518) es ortogonal a 517 y tiene sus propias
        // pruebas; se apaga aquí para que el conteo de mensajes sea determinista sin
        // importar el orden de la suite (su default global es true + canal portal).
        $this->setSetting('helpdesk.auto_reply.enabled', false);
        foreach (range(1, 5) as $weekday) {
            BusinessHour::query()->create(['calendar' => 'default', 'timezone' => 'America/Lima', 'weekday' => $weekday, 'opens_at' => '09:00', 'closes_at' => '18:00']);
        }
        $policy = SlaPolicy::query()->create(['name' => 'Operador', 'scope_type' => 'global', 'is_active' => true]);
        SlaTarget::query()->create(['sla_policy_id' => $policy->id, 'priority' => 'critical', 'first_response_minutes' => 60, 'resolution_minutes' => 240]);

        // La operadora necesita una marca (con entidad legal) para facturar al inquilino.
        $legal = LegalEntity::query()->create(['legal_name' => 'NubeConecta', 'tax_id_type' => 'ruc', 'tax_id' => '20600000001', 'country' => 'PE', 'currency' => 'PEN']);
        Brand::query()->create(['code' => 'OPR', 'name' => 'NubeConecta', 'default_legal_entity_id' => $legal->id, 'status' => 'active', 'locale' => 'es']);

        Carbon::setTestNow('2026-11-02 10:00:00'); // lunes 10:00, dentro del horario
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param list<string> $features @return array{0:User,1:TenantAccount} */
    private function makeTenant(array $features = [], string $status = 'active'): array
    {
        app(CurrentOrganization::class)->set($this->operatorOrg);
        $suffix = strtolower(Str::random(6));
        $plan = SaasPlan::query()->create([
            'code' => 'plan-'.$suffix, 'name' => 'Plan '.$suffix, 'price_minor' => 9900, 'currency' => 'PEN',
            'features' => $features,
        ]);

        $result = app(TenantProvisioner::class)->create([
            'name' => 'Hosting '.$suffix, 'slug' => 'hosting-'.$suffix,
            'admin_name' => 'Admin '.$suffix, 'admin_email' => 'admin-'.$suffix.'@hosting.test',
            'saas_plan_id' => $plan->id,
            // La prueba crea su propia cuenta (abajo) con el estado/fechas que necesita.
            'skip_account' => true,
        ]);
        $tenantOrg = $result['organization'];
        $admin = $result['admin'];
        // El admin recién provisionado debe cambiar clave y enrolar 2FA; para la prueba
        // lo dejamos operativo (sin esos bloqueos de hub.auth).
        $admin->forceFill(['must_change_password' => false, 'mfa_secret' => \App\Modules\Identity\Services\Totp::generateSecret(), 'mfa_method' => 'totp', 'mfa_enabled_at' => now()])->save();

        app(CurrentOrganization::class)->set($this->operatorOrg);
        $timestamps = match ($status) {
            'suspended' => ['activated_at' => now(), 'suspended_at' => now()],
            'cancelled' => ['activated_at' => now(), 'cancelled_at' => now()],
            default => ['activated_at' => now()],
        };
        $account = TenantAccount::query()->create(array_merge([
            'tenant_organization_id' => $tenantOrg->id, 'legal_name' => 'Hosting '.$suffix.' SAC',
            'country' => 'PE', 'contact_name' => 'Admin '.$suffix, 'contact_email' => 'admin-'.$suffix.'@hosting.test',
            'subdomain' => 'hosting'.$suffix, 'saas_plan_id' => $plan->id, 'billing_cycle' => 'monthly', 'status' => $status,
        ], $timestamps));

        // Cliente de facturación del operador (operator_customer_id).
        app(TenantBillingService::class)->ensureOperatorCustomer($account);

        return [$admin->refresh(), $account->refresh()];
    }

    private function actAsTenant(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        app(CurrentOrganization::class)->set((string) $user->organization_id);
        $this->actingAs($user);
    }

    public function test_tenant_opens_lists_and_views_a_ticket_in_the_operator_org(): void
    {
        [$admin, $account] = $this->makeTenant();
        $this->actAsTenant($admin);

        $created = $this->postJson('/api/v1/admin/tenancy/my-support-tickets', [
            'type' => 'incident', 'priority' => 'high', 'subject' => 'No entra al panel', 'body' => 'Error 500.',
        ])->assertCreated()->json('data');

        // RN-TEN-017: vive en la organización operadora, con el cliente operador y la cuenta.
        $this->assertDatabaseHas('tickets', [
            'id' => $created['id'], 'organization_id' => $this->operatorOrg,
            'customer_id' => $account->operator_customer_id, 'tenant_account_id' => $account->id, 'channel' => 'portal',
        ]);

        $this->getJson('/api/v1/admin/tenancy/my-support-tickets')
            ->assertOk()->assertJsonPath('data.0.id', $created['id']);

        $detail = $this->getJson('/api/v1/admin/tenancy/my-support-tickets/'.$created['id'])->assertOk()->json('data');
        $this->assertSame('No entra al panel', $detail['subject']);
        $this->assertCount(1, $detail['messages']);
        $this->assertSame('customer', $detail['messages'][0]['author_type']);
    }

    public function test_operator_sees_which_tenant_and_person_opened_the_ticket(): void
    {
        [$admin, $account] = $this->makeTenant();
        $this->actAsTenant($admin);
        $created = $this->postJson('/api/v1/admin/tenancy/my-support-tickets', [
            'type' => 'incident', 'priority' => 'high', 'subject' => 'Origen del ticket', 'body' => 'x',
        ])->assertCreated()->json('data');

        // El operador abre el detalle del ticket y ve de qué inquilino viene y quién lo abrió.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        app(CurrentOrganization::class)->set($this->operatorOrg);
        $this->actingAs($this->operator);

        $detail = $this->getJson('/api/v1/admin/tickets/'.$created['id'])->assertOk()->json('data');
        $this->assertSame($account->legal_name, $detail['tenant_account']['provider_name']);
        $this->assertSame($admin->name, $detail['opened_by']['name']);
        $this->assertSame($admin->email, $detail['opened_by']['email']);
    }

    public function test_billing_type_routes_to_billing_other_types_to_support(): void
    {
        $this->setSetting('helpdesk.assignment.department_by_type', [
            'incident' => 'support', 'request' => 'support', 'question' => 'support', 'billing' => 'billing',
        ]);
        [$admin] = $this->makeTenant();
        $this->actAsTenant($admin);

        $billing = $this->postJson('/api/v1/admin/tenancy/my-support-tickets', ['type' => 'billing', 'subject' => 'Factura'])->assertCreated()->json('data');
        $incident = $this->postJson('/api/v1/admin/tenancy/my-support-tickets', ['type' => 'incident', 'subject' => 'Caída'])->assertCreated()->json('data');

        $this->assertDatabaseHas('tickets', ['id' => $billing['id'], 'department' => 'billing']);
        $this->assertDatabaseHas('tickets', ['id' => $incident['id'], 'department' => 'support']);
    }

    public function test_complaint_and_security_types_are_rejected(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAsTenant($admin);

        $this->postJson('/api/v1/admin/tenancy/my-support-tickets', ['type' => 'complaint', 'subject' => 'X'])->assertStatus(422);
        $this->postJson('/api/v1/admin/tenancy/my-support-tickets', ['type' => 'security', 'subject' => 'Y'])->assertStatus(422);
    }

    public function test_tenant_cannot_see_another_accounts_ticket_nor_internal_notes(): void
    {
        [$adminA] = $this->makeTenant();
        [$adminB] = $this->makeTenant();

        $this->actAsTenant($adminA);
        $ticket = $this->postJson('/api/v1/admin/tenancy/my-support-tickets', ['type' => 'request', 'subject' => 'Privado', 'body' => 'Mensaje público'])->assertCreated()->json('data');

        // Nota interna del operador: no debe aparecer para el inquilino.
        app(CurrentOrganization::class)->set($this->operatorOrg);
        Ticket::query()->find($ticket['id'])->messages()->create(['author_type' => 'staff', 'is_internal' => true, 'channel' => 'internal', 'body' => 'Nota interna']);

        $this->actAsTenant($adminA);
        $detail = $this->getJson('/api/v1/admin/tenancy/my-support-tickets/'.$ticket['id'])->assertOk()->json('data');
        $this->assertCount(1, $detail['messages']); // solo el público

        // El proveedor B pide el ticket de A → 404 (RN-TEN-018).
        $this->actAsTenant($adminB);
        $this->getJson('/api/v1/admin/tenancy/my-support-tickets/'.$ticket['id'])->assertNotFound();
        $this->getJson('/api/v1/admin/tenancy/my-support-tickets')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_operator_user_without_tenant_account_gets_404(): void
    {
        $this->actingAs($this->operator);
        app(CurrentOrganization::class)->set($this->operatorOrg);
        $this->getJson('/api/v1/admin/tenancy/my-support-tickets')->assertNotFound();
    }

    public function test_suspended_account_opens_cancelled_account_cannot_create_but_replies_open(): void
    {
        [$suspendedAdmin] = $this->makeTenant(status: 'suspended');
        $this->actAsTenant($suspendedAdmin);
        $this->postJson('/api/v1/admin/tenancy/my-support-tickets', ['type' => 'incident', 'subject' => 'Suspendida abre'])->assertCreated();

        [$cancelledAdmin, $cancelledAccount] = $this->makeTenant(status: 'cancelled');
        // Ticket abierto antes de cancelar (lo inserta el servicio en estado válido).
        $this->actAsTenant($cancelledAdmin);
        // La cuenta ya está cancelada: crear → 423.
        $this->postJson('/api/v1/admin/tenancy/my-support-tickets', ['type' => 'incident', 'subject' => 'Cancelada crea'])->assertStatus(423);

        // Pero responde un ticket abierto (creado directamente en estado válido).
        app(CurrentOrganization::class)->set($this->operatorOrg);
        $open = Ticket::query()->create([
            'number' => DB::selectOne('select hub_next_code(?, ?) as code', [$this->operatorOrg, 'ticket'])->code,
            'customer_id' => $cancelledAccount->operator_customer_id, 'tenant_account_id' => $cancelledAccount->id,
            'channel' => 'portal', 'status' => 'open', 'type' => 'request', 'subject' => 'Abierto previo',
        ]);
        $this->actAsTenant($cancelledAdmin);
        $this->postJson('/api/v1/admin/tenancy/my-support-tickets/'.$open->id.'/messages', ['body' => 'Sigo aquí'])->assertCreated();
    }

    public function test_priority_plan_uses_priority_sla_targets(): void
    {
        $this->setSetting('tenancy.support.priority_sla_targets', [
            'critical' => ['first_response' => ['value' => 1, 'unit' => 'business_hours'], 'resolution' => ['value' => 2, 'unit' => 'business_hours']],
        ]);

        [$priorityAdmin] = $this->makeTenant(features: ['priority_support']);
        $this->actAsTenant($priorityAdmin);
        $priority = $this->postJson('/api/v1/admin/tenancy/my-support-tickets', ['type' => 'incident', 'priority' => 'critical', 'subject' => 'Crítico prio'])->assertCreated()->json('data');

        [$standardAdmin] = $this->makeTenant();
        $this->actAsTenant($standardAdmin);
        $standard = $this->postJson('/api/v1/admin/tenancy/my-support-tickets', ['type' => 'incident', 'priority' => 'critical', 'subject' => 'Crítico normal'])->assertCreated()->json('data');

        // Prioritario: 2 horas hábiles de solución (120 min) < normal: 4 horas (240 min).
        $this->assertNotNull($priority['resolution_due_at']);
        $this->assertNotNull($standard['resolution_due_at']);
        $this->assertTrue(
            CarbonImmutable::parse($priority['resolution_due_at'])->lessThan(CarbonImmutable::parse($standard['resolution_due_at'])),
            'El SLA prioritario debe vencer antes que el normal.',
        );
    }

    public function test_closing_account_closes_its_open_tickets(): void
    {
        [$admin, $account] = $this->makeTenant();
        $this->actAsTenant($admin);
        $ticket = $this->postJson('/api/v1/admin/tenancy/my-support-tickets', ['type' => 'incident', 'subject' => 'Abierto'])->assertCreated()->json('data');

        // Cierre de la cuenta (RN-TEN-021): el observador cierra sus tickets abiertos.
        app(CurrentOrganization::class)->set($this->operatorOrg);
        $account->forceFill(['status' => 'closed', 'cancelled_at' => now(), 'closed_at' => now(), 'data_purge_after' => now()->addDays(30)->toDateString()])->save();

        $this->assertDatabaseHas('tickets', ['id' => $ticket['id'], 'status' => 'closed']);
        $this->assertSame('system', DB::table('ticket_messages')->where('ticket_id', $ticket['id'])->orderByDesc('created_at')->value('author_type'));
    }

    public function test_tenant_attaches_a_file_to_its_ticket_and_downloads_it(): void
    {
        Storage::fake('local');
        config(['hub.files.disk' => 'local', 'hub.files.max_bytes' => 10 * 1024 * 1024]);

        [$admin, $account] = $this->makeTenant();
        $this->actAsTenant($admin);

        $ticket = $this->postJson('/api/v1/admin/tenancy/my-support-tickets', ['type' => 'incident', 'subject' => 'Con adjunto'])->assertCreated()->json('data');

        $uploaded = $this->post('/api/v1/admin/tenancy/my-support-tickets/'.$ticket['id'].'/attachments', [
            'file' => UploadedFile::fake()->create('evidencia.pdf', 40, 'application/pdf'),
        ])->assertCreated()->json('data');

        // El File queda en la organización OPERADORA (junto al ticket), como adjunto de cliente.
        $this->assertDatabaseHas('files', [
            'id' => $uploaded['id'], 'organization_id' => $this->operatorOrg,
            'visibility' => 'customer', 'attachable_type' => 'ticket', 'attachable_id' => $ticket['id'],
        ]);

        // Aparece en el detalle del ticket (metadato, sin exponer la visibilidad).
        $detail = $this->getJson('/api/v1/admin/tenancy/my-support-tickets/'.$ticket['id'])->assertOk()->json('data');
        $this->assertCount(1, $detail['attachments']);
        $this->assertSame('evidencia.pdf', $detail['attachments'][0]['original_name']);
        $this->assertArrayNotHasKey('visibility', $detail['attachments'][0]);

        // Descarga: URL temporal.
        $download = $this->getJson('/api/v1/admin/tenancy/my-support-tickets/'.$ticket['id'].'/attachments/'.$uploaded['id'])->assertOk()->json('data');
        $this->assertNotNull($download['temporary_url']);
    }

    public function test_tenant_cannot_attach_to_or_download_from_another_accounts_ticket(): void
    {
        Storage::fake('local');
        config(['hub.files.disk' => 'local']);

        [$adminA] = $this->makeTenant();
        [$adminB] = $this->makeTenant();

        $this->actAsTenant($adminA);
        $ticket = $this->postJson('/api/v1/admin/tenancy/my-support-tickets', ['type' => 'request', 'subject' => 'De A'])->assertCreated()->json('data');
        $file = $this->post('/api/v1/admin/tenancy/my-support-tickets/'.$ticket['id'].'/attachments', [
            'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
        ])->assertCreated()->json('data');

        // El proveedor B no puede adjuntar ni descargar en el ticket de A (RN-TEN-018).
        $this->actAsTenant($adminB);
        $this->post('/api/v1/admin/tenancy/my-support-tickets/'.$ticket['id'].'/attachments', [
            'file' => UploadedFile::fake()->create('b.pdf', 10, 'application/pdf'),
        ])->assertNotFound();
        $this->getJson('/api/v1/admin/tenancy/my-support-tickets/'.$ticket['id'].'/attachments/'.$file['id'])->assertNotFound();
    }

    public function test_subscription_exposes_priority_support_flag(): void
    {
        [$priorityAdmin] = $this->makeTenant(features: ['priority_support']);
        $this->actAsTenant($priorityAdmin);
        $this->getJson('/api/v1/admin/my-subscription')->assertOk()->assertJsonPath('data.plan.priority_support', true);

        [$standardAdmin] = $this->makeTenant();
        $this->actAsTenant($standardAdmin);
        $this->getJson('/api/v1/admin/my-subscription')->assertOk()->assertJsonPath('data.plan.priority_support', false);
    }

    public function test_operator_inbox_shows_provider_and_plan_and_filters_by_provider(): void
    {
        [$admin, $account] = $this->makeTenant(features: ['priority_support']);
        $this->actAsTenant($admin);
        $this->postJson('/api/v1/admin/tenancy/my-support-tickets', ['type' => 'incident', 'subject' => 'Del proveedor'])->assertCreated();

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->operator);
        app(CurrentOrganization::class)->set($this->operatorOrg);
        $list = $this->getJson('/api/v1/admin/tickets?tenant_account_id='.$account->id)->assertOk()->json('data');

        $this->assertNotEmpty($list);
        foreach ($list as $row) {
            $this->assertSame($account->id, $row['tenant_account_id']);
        }
        $this->assertSame($account->legal_name, $list[0]['tenant_account']['provider_name']);
        $this->assertNotEmpty($list[0]['tenant_account']['plan']);
    }
}
