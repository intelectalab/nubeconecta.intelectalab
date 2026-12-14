<?php

declare(strict_types=1);

namespace Tests\Feature\Monitoring;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Identity\Models\Organization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** Portal: Estado del servicio — solo incidentes públicos abiertos de la organización del cliente. */
final class PortalStatusTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private string $orgId;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = $this->makeUser(['admin'], mfa: true);
        $this->orgId = $admin->organization_id;
        $this->actingAs($admin);

        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad Estado SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');
        $brand = $this->postJson('/api/v1/admin/brands', ['code' => 'marca-st', 'name' => 'Marca Estado', 'portal_domain' => 'portal.st.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
        $customerId = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'Cliente Estado SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20100070970',
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $brand,
        ])->assertCreated()->json('data.id');
        $contactId = $this->postJson("/api/v1/admin/customers/{$customerId}/contacts", [
            'name' => 'Contacto', 'email' => 'c@st.test', 'roles' => ['administrative'], 'portal_role' => 'customer_admin',
        ])->assertCreated()->json('data.id');
        $this->customer = User::query()->findOrFail(Contact::query()->findOrFail($contactId)->user_id);
    }

    private function incident(string $org, string $title, string $sev = 'low', string $status = 'open', bool $public = true, $startedAt = null): void
    {
        DB::table('incidents')->insert([
            'id' => Str::uuid(), 'organization_id' => $org, 'number' => 'INC-'.Str::upper(Str::random(6)),
            'title' => $title, 'severity' => $sev, 'status' => $status, 'started_at' => $startedAt ?? now()->subHour(),
            'resolved_at' => $status === 'resolved' ? now() : null, 'is_public' => $public, 'public_summary' => 'Resumen público',
            'root_cause' => 'CAUSA-SECRETA', 'notes_internal' => 'NOTA-SECRETA',
        ]);
    }

    private function asCustomer(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->customer);
    }

    public function test_customer_sees_only_public_open_incidents_of_own_org(): void
    {
        $other = (string) Organization::query()->create(['name' => 'Otra', 'slug' => 'otra-'.Str::random(5), 'kind' => 'tenant', 'country' => 'PE'])->id;
        $this->incident($this->orgId, 'Visible');
        $this->incident($this->orgId, 'Privado', public: false);
        $this->incident($this->orgId, 'Resuelto', status: 'resolved');
        $this->incident($other, 'Ajeno');
        $this->asCustomer();

        $res = $this->getJson('/api/v1/portal/status')->assertOk();
        $this->assertSame(['Visible'], array_column($res->json('data.active'), 'title'));
        $this->assertSame([], $res->json('data.scheduled'));
        $this->assertSame('degraded', $res->json('data.status'));
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('SECRETA', $res->getContent());
        $this->assertStringNotContainsString('root_cause', $res->getContent());
        $this->assertStringNotContainsString('notes_internal', $res->getContent());
    }

    public function test_future_incident_is_scheduled_and_does_not_affect_status(): void
    {
        $this->incident($this->orgId, 'Mantenimiento', 'critical', startedAt: now()->addDay());
        $this->asCustomer();

        $res = $this->getJson('/api/v1/portal/status')->assertOk();
        $this->assertSame([], $res->json('data.active'));
        $this->assertSame(['Mantenimiento'], array_column($res->json('data.scheduled'), 'title'));
        $this->assertSame('operational', $res->json('data.status'));
    }

    public function test_critical_active_incident_is_major_outage(): void
    {
        $this->incident($this->orgId, 'Caída', 'critical');
        $this->asCustomer();

        $this->getJson('/api/v1/portal/status')->assertOk()->assertJsonPath('data.status', 'major_outage');
    }
}
