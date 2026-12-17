<?php

declare(strict_types=1);

namespace Tests\Feature\ServiceMap;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** MAP fase 2: CRUD de escritura del panel y vista del portal. */
final class ServiceMapWriteTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $admin;

    private string $org;

    private string $brand;

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->org = $this->admin->organization_id;
        $this->actAs($this->admin);
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Emisora Map SAC', 'tax_id' => '20000000001', 'fiscal_address' => 'Av. Prueba 123, Lima'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'map-w', 'name' => 'Map W', 'portal_domain' => 'portal.map-w.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
    }

    /** @return array{id: string, user: User} */
    private function customerWithPortalUser(string $name, string $taxId, string $email): array
    {
        $id = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => $name, 'tax_id_type' => 'ruc', 'tax_id' => $taxId,
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data.id');
        $contact = $this->postJson("/api/v1/admin/customers/{$id}/contacts", [
            'name' => 'Contacto', 'email' => $email, 'roles' => ['administrative'], 'portal_role' => 'customer_admin',
        ])->assertCreated()->json('data.id');

        return ['id' => $id, 'user' => User::query()->findOrFail(Contact::query()->findOrFail($contact)->user_id)];
    }

    private function project(string $customer, string $name = 'Web de turismo'): string
    {
        return $this->postJson('/api/v1/admin/service-map/projects', ['customer_id' => $customer, 'name' => $name])->assertCreated()->json('data.id');
    }

    private function makeComponent(string $project, array $extra = []): string
    {
        return $this->postJson('/api/v1/admin/service-map/components', $extra + ['client_project_id' => $project, 'kind' => 'wordpress_site', 'public_label' => 'Sitio web'])->assertCreated()->json('data.id');
    }

    public function test_project_crud_with_audit(): void
    {
        $c = $this->customerWithPortalUser('Cliente W1 SAC', '20100070970', 'w1@cliente.test');
        $res = $this->postJson('/api/v1/admin/service-map/projects', ['customer_id' => $c['id'], 'name' => 'Web', 'description' => 'Sitio principal'])->assertCreated()
            ->assertJsonPath('data.status', 'active')->assertJsonPath('data.version', 1);
        $id = $res->json('data.id');

        $this->getJson("/api/v1/admin/service-map/projects/{$id}")->assertOk()->assertJsonPath('data.name', 'Web');
        $this->getJson('/api/v1/admin/service-map/projects?filter[customer_id]='.$c['id'])->assertOk()->assertJsonCount(1, 'data');

        $this->patchJson("/api/v1/admin/service-map/projects/{$id}", ['name' => 'Web 2', 'status' => 'inactive', 'version' => 1])->assertOk()
            ->assertJsonPath('data.name', 'Web 2')->assertJsonPath('data.version', 2);

        $this->deleteJson("/api/v1/admin/service-map/projects/{$id}")->assertNoContent();
        $this->getJson("/api/v1/admin/service-map/projects/{$id}")->assertNotFound();
        $this->assertGreaterThanOrEqual(3, DB::table('audit_events')->where('entity_id', $id)->count());
    }

    public function test_stale_version_returns_409(): void
    {
        $c = $this->customerWithPortalUser('Cliente W2 SAC', '20000000028', 'w2@cliente.test');
        $p = $this->project($c['id']);
        $comp = $this->makeComponent($p);
        $this->patchJson("/api/v1/admin/service-map/projects/{$p}", ['name' => 'Nuevo', 'version' => 1])->assertOk();
        $this->assertProblem($this->patchJson("/api/v1/admin/service-map/projects/{$p}", ['name' => 'Viejo', 'version' => 1]), 409, 'version_conflict');
        $this->patchJson("/api/v1/admin/service-map/components/{$comp}", ['public_label' => 'Uno', 'version' => 1])->assertOk();
        $this->assertProblem($this->patchJson("/api/v1/admin/service-map/components/{$comp}", ['public_label' => 'Dos', 'version' => 1]), 409, 'version_conflict');
    }

    public function test_component_crud_validation_and_dependency_cleanup(): void
    {
        $c = $this->customerWithPortalUser('Cliente W3 SAC', '20000000036', 'w3@cliente.test');
        $p = $this->project($c['id']);
        $site = $this->makeComponent($p, ['notes_internal' => 'nota', 'visible_to_customer' => false]);
        $dns = $this->makeComponent($p, ['kind' => 'dns', 'public_label' => 'DNS']);

        $this->postJson('/api/v1/admin/service-map/components', ['client_project_id' => $p, 'kind' => 'inventada', 'public_label' => 'X'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/service-map/components', ['client_project_id' => (string) Str::uuid(), 'kind' => 'dns', 'public_label' => 'X'])->assertUnprocessable();

        $dep = $this->postJson('/api/v1/admin/service-map/dependencies', ['from_component_id' => $site, 'to_component_id' => $dns, 'kind' => 'resolves_via'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/service-map/dependencies', ['from_component_id' => $site, 'to_component_id' => $dns, 'kind' => 'resolves_via'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/service-map/dependencies', ['from_component_id' => $site, 'to_component_id' => $site, 'kind' => 'depends_on'])->assertUnprocessable();

        // El proyecto con componentes no se elimina.
        $this->deleteJson("/api/v1/admin/service-map/projects/{$p}")->assertUnprocessable();
        $this->deleteJson("/api/v1/admin/service-map/components/{$dns}")->assertNoContent();
        $this->assertSame(0, DB::table('component_dependencies')->where('id', $dep)->count());
        $this->getJson("/api/v1/admin/service-map/components/{$site}")->assertOk()->assertJsonPath('data.notes_internal', 'nota');
    }

    public function test_dependency_rejects_components_of_other_project_or_organization(): void
    {
        $c = $this->customerWithPortalUser('Cliente W4 SAC', '20000000044', 'w4@cliente.test');
        $p1 = $this->project($c['id'], 'P1');
        $p2 = $this->project($c['id'], 'P2');
        $a = $this->makeComponent($p1);
        $b = $this->makeComponent($p2);
        $this->postJson('/api/v1/admin/service-map/dependencies', ['from_component_id' => $a, 'to_component_id' => $b, 'kind' => 'depends_on'])
            ->assertUnprocessable()->assertJsonPath('errors.to_component_id.0', 'Ambos componentes deben ser del mismo proyecto.');

        // Componente de otra organización (insertado directo): ni como destino ni como origen.
        $other = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $other, 'name' => 'Otra org', 'slug' => 'otra-'.substr($other, 0, 6)]);
        $foreignCustomer = (string) Str::uuid();
        DB::table('customers')->insert(['id' => $foreignCustomer, 'organization_id' => $other, 'code' => 'CLI-X', 'type' => 'company', 'legal_name' => 'Ajeno', 'normalized_name' => 'ajeno', 'origin_brand_id' => $this->brand, 'country' => 'PE', 'currency' => 'PEN']);
        $fp = (string) Str::uuid();
        DB::table('client_projects')->insert(['id' => $fp, 'organization_id' => $other, 'customer_id' => $foreignCustomer, 'name' => 'Ajeno']);
        $fc = (string) Str::uuid();
        DB::table('project_components')->insert(['id' => $fc, 'organization_id' => $other, 'client_project_id' => $fp, 'kind' => 'dns', 'public_label' => 'Ajeno']);

        $this->postJson('/api/v1/admin/service-map/dependencies', ['from_component_id' => $a, 'to_component_id' => $fc, 'kind' => 'depends_on'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/service-map/dependencies', ['from_component_id' => $fc, 'to_component_id' => $a, 'kind' => 'depends_on'])->assertUnprocessable();

        // Referencias de otra organización o proyecto ajeno al crear/editar.
        $this->postJson('/api/v1/admin/service-map/components', ['client_project_id' => $fp, 'kind' => 'dns', 'public_label' => 'X'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/service-map/components', ['client_project_id' => $p1, 'kind' => 'dns', 'public_label' => 'X', 'service_id' => (string) Str::uuid()])->assertUnprocessable();
        $this->postJson('/api/v1/admin/service-map/projects', ['customer_id' => $foreignCustomer, 'name' => 'Cruce'])->assertUnprocessable();

        // Aislamiento: el panel no ve ni toca lo ajeno.
        $this->getJson("/api/v1/admin/service-map/projects/{$fp}")->assertNotFound();
        $this->getJson("/api/v1/admin/service-map/components/{$fc}")->assertNotFound();
        $this->patchJson("/api/v1/admin/service-map/components/{$fc}", ['public_label' => 'Hack', 'version' => 1])->assertNotFound();
        $this->deleteJson("/api/v1/admin/service-map/components/{$fc}")->assertNotFound();
        $this->postJson("/api/v1/admin/service-map/components/{$fc}/metrics", ['metric' => 'disk_used', 'value' => 1, 'unit' => 'GB', 'measured_at' => '2026-01-01T00:00:00Z'])->assertNotFound();
        $ids = array_column($this->getJson('/api/v1/admin/service-map/components')->assertOk()->json('data'), 'id');
        $this->assertNotContains($fc, $ids);
    }

    public function test_metrics_are_recorded_as_manual_and_listed(): void
    {
        $c = $this->customerWithPortalUser('Cliente W5 SAC', '20000000052', 'w5@cliente.test');
        $comp = $this->makeComponent($this->project($c['id']));
        $this->postJson("/api/v1/admin/service-map/components/{$comp}/metrics", ['metric' => 'disk_used', 'value' => 12.5, 'unit' => 'GB', 'measured_at' => '2026-01-01T00:00:00Z', 'is_public' => true])
            ->assertCreated()->assertJsonPath('data.source', 'manual')->assertJsonPath('data.is_public', true);
        $this->postJson("/api/v1/admin/service-map/components/{$comp}/metrics", ['metric' => 'Mal Nombre', 'value' => 1, 'unit' => 'GB', 'measured_at' => '2026-01-01T00:00:00Z'])->assertUnprocessable();
        $this->getJson("/api/v1/admin/service-map/components/{$comp}/metrics")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_write_requires_permission(): void
    {
        $c = $this->customerWithPortalUser('Cliente W6 SAC', '20000000095', 'w6@cliente.test');
        $p = $this->project($c['id']);
        // El rol de ventas solo ve el mapa (service_map.*.view).
        $this->actAs($this->makeUser(['sales'], mfa: true));
        $this->getJson('/api/v1/admin/service-map/projects')->assertOk();
        $this->postJson('/api/v1/admin/service-map/projects', ['customer_id' => $c['id'], 'name' => 'X'])->assertForbidden();
        $this->patchJson("/api/v1/admin/service-map/projects/{$p}", ['name' => 'X', 'version' => 1])->assertForbidden();
        $this->deleteJson("/api/v1/admin/service-map/projects/{$p}")->assertForbidden();
        $this->postJson('/api/v1/admin/service-map/components', ['client_project_id' => $p, 'kind' => 'dns', 'public_label' => 'X'])->assertForbidden();
        $this->postJson('/api/v1/admin/service-map/dependencies', ['from_component_id' => (string) Str::uuid(), 'to_component_id' => (string) Str::uuid(), 'kind' => 'other'])->assertForbidden();
    }

    public function test_portal_sees_only_visible_and_public_without_internal_data(): void
    {
        $a = $this->customerWithPortalUser('Cliente PA SAC', '20000000079', 'pa@cliente.test');
        $b = $this->customerWithPortalUser('Cliente PB SAC', '20000000087', 'pb@cliente.test');
        $pa = $this->project($a['id'], 'Proyecto A');
        $this->project($a['id'], 'Proyecto archivado A');
        DB::table('client_projects')->where('name', 'Proyecto archivado A')->update(['status' => 'archived']);
        $pb = $this->project($b['id'], 'Proyecto B');

        $site = $this->makeComponent($pa, ['public_label' => 'Sitio visible', 'internal_name' => 'srv-secreto-01', 'notes_internal' => 'clave en la nota', 'visible_to_customer' => true]);
        $hidden = $this->makeComponent($pa, ['kind' => 'server', 'public_label' => 'Servidor oculto', 'visible_to_customer' => false]);
        $this->makeComponent($pb, ['public_label' => 'Componente de B']);
        $this->postJson('/api/v1/admin/service-map/dependencies', ['from_component_id' => $site, 'to_component_id' => $hidden, 'kind' => 'hosted_on'])->assertCreated();
        foreach ([['disk_used', true], ['costo_interno', false]] as [$metric, $public]) {
            $this->postJson("/api/v1/admin/service-map/components/{$site}/metrics", ['metric' => $metric, 'value' => 5, 'unit' => 'GB', 'measured_at' => '2026-01-01T00:00:00Z', 'is_public' => $public])->assertCreated();
        }

        $this->actAs($a['user']);
        $res = $this->getJson('/api/v1/portal/projects')->assertOk();
        $this->assertSame(['Proyecto A'], array_column($res->json('data'), 'name'));
        $components = $res->json('data.0.components');
        $this->assertSame(['Sitio visible'], array_column($components, 'label'));
        $this->assertSame(['disk_used'], array_column($components[0]['metrics'], 'metric'));
        $this->assertSame([], $res->json('data.0.dependencies'));

        $raw = json_encode($res->json());
        foreach (['srv-secreto-01', 'clave en la nota', 'Servidor oculto', 'costo_interno', 'notes_internal', 'internal_name', 'provider_account_id', 'Componente de B', 'technical_owner_id'] as $leak) {
            $this->assertStringNotContainsString($leak, $raw);
        }

        $this->getJson("/api/v1/portal/projects/{$pa}")->assertOk()->assertJsonPath('data.name', 'Proyecto A');
        $this->assertProblem($this->getJson("/api/v1/portal/projects/{$pb}"), 404, 'not_found');
    }

    public function test_portal_route_is_closed_to_staff_users(): void
    {
        $a = $this->customerWithPortalUser('Cliente PC SAC', '20000000095', 'pc@cliente.test');
        $this->project($a['id']);
        $this->actAs($this->admin);
        $this->getJson('/api/v1/portal/projects')->assertForbidden();
    }
}
