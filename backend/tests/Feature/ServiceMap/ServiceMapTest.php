<?php

declare(strict_types=1);

namespace Tests\Feature\ServiceMap;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** MAP fase 1: mapa de servicios del cliente (lectura, panel). */
final class ServiceMapTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private string $org;

    private string $brand;

    private function customer(string $org, string $code): string
    {
        $id = (string) Str::uuid();
        DB::table('customers')->insert(['id' => $id, 'organization_id' => $org, 'code' => $code, 'type' => 'company', 'legal_name' => 'Cliente '.$code, 'normalized_name' => 'cliente '.$code, 'origin_brand_id' => $this->brand, 'country' => 'PE', 'currency' => 'PEN']);

        return $id;
    }

    /** @return array{0: string, 1: string, 2: string} proyecto, componente sitio, componente dominio */
    private function seedMap(string $org, string $customer): array
    {
        $project = (string) Str::uuid();
        DB::table('client_projects')->insert(['id' => $project, 'organization_id' => $org, 'customer_id' => $customer, 'name' => 'Web de turismo']);
        $site = (string) Str::uuid();
        $domain = (string) Str::uuid();
        // Ambas filas deben llevar las MISMAS claves en el MISMO orden: el insert por lotes de
        // Laravel toma las columnas de la primera fila y vincula el resto por posición.
        DB::table('project_components')->insert([
            ['id' => $site, 'organization_id' => $org, 'client_project_id' => $project, 'kind' => 'wordpress_site', 'public_label' => 'Sitio web', 'notes_internal' => 'nota interna', 'visible_to_customer' => true, 'sort_order' => 1],
            ['id' => $domain, 'organization_id' => $org, 'client_project_id' => $project, 'kind' => 'domain', 'public_label' => 'Dominio', 'notes_internal' => null, 'visible_to_customer' => false, 'sort_order' => 2],
        ]);
        DB::table('component_dependencies')->insert(['id' => (string) Str::uuid(), 'organization_id' => $org, 'from_component_id' => $site, 'to_component_id' => $domain, 'kind' => 'resolves_via']);
        foreach ([['2026-01-01 10:00:00', 10], ['2026-02-01 10:00:00', 20]] as [$at, $v]) {
            DB::table('component_metrics')->insert(['id' => (string) Str::uuid(), 'organization_id' => $org, 'project_component_id' => $site, 'metric' => 'disk_used', 'value' => $v, 'unit' => 'GB', 'measured_at' => $at]);
        }

        return [$project, $site, $domain];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = (string) DB::table('organizations')->value('id');
        $this->actingAs($this->makeUser(['admin'], mfa: true));
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Emisora Map SAC', 'tax_id' => '20000000001', 'fiscal_address' => 'Av. Prueba 123, Lima'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'map-a', 'name' => 'Map A', 'portal_domain' => 'portal.map-a.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
    }

    public function test_returns_projects_components_dependencies_and_latest_metric(): void
    {
        $customer = $this->customer($this->org, 'CLI-MAP1');
        [, $site, $domain] = $this->seedMap($this->org, $customer);

        $data = $this->getJson("/api/v1/admin/customers/{$customer}/service-map")->assertOk()->json('data');

        $this->assertCount(1, $data);
        $this->assertSame('Web de turismo', $data[0]['name']);
        $this->assertSame([$site, $domain], array_column($data[0]['components'], 'id'));
        $this->assertSame('nota interna', $data[0]['components'][0]['notes_internal']);
        $this->assertFalse($data[0]['components'][1]['visible_to_customer']);
        $this->assertCount(1, $data[0]['components'][0]['metrics']);
        $this->assertEquals(20, $data[0]['components'][0]['metrics'][0]['value']);
        $this->assertSame('resolves_via', $data[0]['dependencies'][0]['kind']);
        $this->assertSame($site, $data[0]['dependencies'][0]['from_component_id']);
    }

    public function test_customer_without_projects_returns_empty_map(): void
    {
        $customer = $this->customer($this->org, 'CLI-MAP2');
        $this->getJson("/api/v1/admin/customers/{$customer}/service-map")->assertOk()->assertJsonPath('data', []);
    }

    public function test_other_organization_customer_is_not_found(): void
    {
        $other = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $other, 'name' => 'Otra org map', 'slug' => 'otra-map-'.substr($other, 0, 6)]);
        $foreign = $this->customer($other, 'CLI-AJENO');
        $this->seedMap($other, $foreign);

        $this->getJson("/api/v1/admin/customers/{$foreign}/service-map")->assertNotFound();

        // Proyectos ajenos tampoco aparecen colgados de un cliente propio.
        $mine = $this->customer($this->org, 'CLI-MAP3');
        $this->getJson("/api/v1/admin/customers/{$mine}/service-map")->assertOk()->assertJsonPath('data', []);
    }

    public function test_requires_permission_and_authentication(): void
    {
        $customer = $this->customer($this->org, 'CLI-MAP4');
        $this->actingAs($this->makeUser([], mfa: true));
        $this->getJson("/api/v1/admin/customers/{$customer}/service-map")->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->getJson("/api/v1/admin/customers/{$customer}/service-map")->assertUnauthorized();
    }
}
