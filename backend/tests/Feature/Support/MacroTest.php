<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

final class MacroTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agent = $this->makeUser(['support'], mfa: true);
        $this->actingAs($this->agent);
    }

    public function test_crud_filters_and_version_guard(): void
    {
        $macro = $this->postJson('/api/v1/admin/macros', [
            'title' => 'Saludo inicial', 'body' => 'Hola, gracias por escribirnos. Estamos revisando su caso.', 'category' => 'general',
        ])->assertCreated()->json('data');
        $this->assertSame('Saludo inicial', $macro['title']);
        $this->assertTrue($macro['is_active']);

        $this->postJson('/api/v1/admin/macros', ['title' => 'Cierre', 'body' => 'Quedamos atentos a cualquier consulta.', 'category' => 'cierre', 'sort_order' => 5])->assertCreated();

        // Listado ordenado por sort_order (defaultSort) y filtro por categoría.
        $this->getJson('/api/v1/admin/macros')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/macros?filter[category]=cierre')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Cierre');

        // PATCH con VersionGuard: desactivar.
        $this->patchJson('/api/v1/admin/macros/'.$macro['id'], ['version' => $macro['version'], 'is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->getJson('/api/v1/admin/macros?filter[is_active]=false')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Saludo inicial');

        // Baja lógica.
        $this->deleteJson('/api/v1/admin/macros/'.$macro['id'])->assertNoContent();
        $this->getJson('/api/v1/admin/macros/'.$macro['id'])->assertStatus(404);
    }

    public function test_title_unique_per_organization(): void
    {
        $this->postJson('/api/v1/admin/macros', ['title' => 'Repetida', 'body' => 'Primera.'])->assertCreated();
        $this->assertProblem($this->postJson('/api/v1/admin/macros', ['title' => 'Repetida', 'body' => 'Segunda.']), 422, 'validation_failed');
    }

    public function test_permission_required_and_org_isolation(): void
    {
        $macro = $this->postJson('/api/v1/admin/macros', ['title' => 'Interna', 'body' => 'Texto.'])->assertCreated()->json('data');

        // Un rol sin helpdesk.* no puede crear macros.
        $sales = $this->makeUser(['sales'], mfa: true);
        $this->actingAs($sales);
        $this->assertProblem($this->postJson('/api/v1/admin/macros', ['title' => 'X', 'body' => 'Y']), 403, 'forbidden');

        // Una macro de otra organización responde 404 (scope por organización).
        $otherOrg = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $otherOrg, 'name' => 'Otra', 'slug' => 'otra-macro']);
        $otherId = (string) Str::uuid();
        DB::table('support_macros')->insert(['id' => $otherId, 'organization_id' => $otherOrg, 'title' => 'Ajena', 'body' => 'Z']);
        $this->actingAs($this->agent);
        $this->getJson('/api/v1/admin/macros/'.$otherId)->assertStatus(404);
        $this->getJson('/api/v1/admin/macros')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Interna');
        $this->assertSame('Interna', $macro['title']);
    }
}
