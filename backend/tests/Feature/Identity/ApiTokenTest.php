<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Models\Organization;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;

/**
 * Tokens de la API pública (M-IDN §10, función api_access). Cubre: permiso exigido,
 * alta con valor en claro una sola vez, listado sin el secreto, revocación auditada,
 * validación de alcances y —lo esencial— que un token bearer solo llega a la lista
 * blanca de endpoints y solo con el alcance que lleva (seguro por defecto).
 */
final class ApiTokenTest extends IdentityTestCase
{
    public function test_requires_permission(): void
    {
        $this->setSetting('security.mfa.required_for_staff', false);
        $this->actingAs($this->makeUser(['support']));

        $this->assertProblem($this->getJson('/api/v1/admin/api-tokens'), 403, 'forbidden');
        $this->assertProblem($this->postJson('/api/v1/admin/api-tokens', ['name' => 'X', 'abilities' => ['services:read']]), 403, 'forbidden');
    }

    public function test_create_reveals_once_lists_without_secret_and_revokes(): void
    {
        $admin = $this->makeUser(['superadmin'], mfa: true);
        $this->actingAs($admin);

        $created = $this->postJson('/api/v1/admin/api-tokens', [
            'name' => 'Integración facturación', 'abilities' => ['services:read', 'tickets:write'],
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Integración facturación')
            ->assertJsonPath('data.abilities', ['services:read', 'tickets:write']);
        $plain = $created->json('data.plain_text_token');
        $id = $created->json('data.id');
        $this->assertNotEmpty($plain);

        // El secreto nunca vuelve a aparecer (ni en listado ni en el detalle).
        $list = $this->getJson('/api/v1/admin/api-tokens')->assertOk()->assertJsonCount(1, 'data');
        $this->assertArrayNotHasKey('plain_text_token', $list->json('data.0'));
        $this->getJson("/api/v1/admin/api-tokens/{$id}")->assertOk()
            ->assertJsonMissingPath('data.plain_text_token')
            ->assertJsonPath('data.organization_id', $admin->organization_id);

        // El alta queda auditada (audit_events es solo de inserción); el id del token va en metadata.
        $this->assertSame(1, DB::table('audit_events')->where('entity_type', 'api_token')->where('action', 'api_token.created')
            ->whereRaw("metadata->>'token_id' = ?", [(string) $id])->count());

        $this->deleteJson("/api/v1/admin/api-tokens/{$id}")->assertNoContent();
        $this->getJson('/api/v1/admin/api-tokens')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(1, DB::table('audit_events')->where('entity_type', 'api_token')->where('action', 'api_token.deleted')->count());
    }

    public function test_rejects_unknown_ability(): void
    {
        $this->actingAs($this->makeUser(['superadmin'], mfa: true));

        $this->assertProblem($this->postJson('/api/v1/admin/api-tokens', [
            'name' => 'Mal', 'abilities' => ['everything'],
        ]), 422, 'validation_failed');
    }

    public function test_bearer_token_is_confined_to_allowlisted_endpoints_and_abilities(): void
    {
        $this->setSetting('security.mfa.required_for_staff', false);
        $admin = $this->makeUser(['superadmin'], mfa: true);
        $plain = $admin->createToken('solo-servicios', ['services:read'])->plainTextToken;

        // Endpoint en la lista blanca cuyo alcance lleva el token: pasa.
        $this->withToken($plain)->getJson('/api/v1/admin/services')->assertOk();

        // Endpoint en la lista blanca pero con otro alcance que el token no tiene: 403.
        $this->assertProblem($this->withToken($plain)->getJson('/api/v1/admin/tickets'), 403, 'token_missing_ability');

        // Endpoint fuera de la lista blanca (gestión de usuarios): 403 aunque el dueño tenga permiso.
        $this->assertProblem($this->withToken($plain)->getJson('/api/v1/admin/users'), 403, 'token_endpoint_not_allowed');
    }

    public function test_tokens_are_scoped_to_the_organization(): void
    {
        $this->setSetting('security.mfa.required_for_staff', false);
        $mine = $this->makeUser(['superadmin'], mfa: true);

        // Un token de OTRA organización: no debe verse ni poder tocarse desde la mía.
        $orgB = Organization::query()->create(['name' => 'Inquilino B', 'slug' => 'inquilino-b-tok', 'country' => 'PE']);
        $otherId = app(CurrentOrganization::class)->runAs($orgB->id, function () {
            $other = User::factory()->create();

            return $other->createToken('ajeno', ['services:read'])->accessToken->id;
        });

        $this->actingAs($mine);
        $this->getJson('/api/v1/admin/api-tokens')->assertOk()->assertJsonCount(0, 'data');
        $this->assertProblem($this->getJson("/api/v1/admin/api-tokens/{$otherId}"), 404, 'not_found');
        $this->assertProblem($this->deleteJson("/api/v1/admin/api-tokens/{$otherId}"), 404, 'not_found');
    }
}
