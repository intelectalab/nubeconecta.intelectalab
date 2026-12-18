<?php

declare(strict_types=1);

namespace Tests\Feature\Landing;

use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\LegalEntity;
use App\Modules\Identity\Models\Organization;
use App\Modules\Support\Models\PrivacyRequest;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Formulario público de solicitud de datos personales (ARCO, Ley 29733) en la landing Blade.
 * Reutiliza PrivacyRequestRegistrar; la marca y la organización se fijan en el servidor.
 */
final class LandingPrivacyRequestTest extends IdentityTestCase
{
    private string $operatorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withHeaders(['Accept' => 'text/html', 'Origin' => null, 'Referer' => null]);
        Mail::fake();

        $this->operatorId = (string) Organization::query()->operators()->orderBy('created_at')->value('id');
        app(CurrentOrganization::class)->set($this->operatorId);

        $legal = LegalEntity::query()->create(['legal_name' => 'Soluciones Creativas SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20600000001', 'country' => 'PE', 'currency' => 'PEN']);
        Brand::query()->create(['code' => 'nubeconecta', 'name' => 'NubeConecta', 'default_legal_entity_id' => $legal->id, 'status' => 'active', 'locale' => 'es']);
    }

    /** @return array<string,mixed> */
    private function payload(array $over = []): array
    {
        return array_merge([
            'request_type' => 'access',
            'requester_name' => 'Juan Pérez',
            'requester_email' => 'Juan@Example.com',
            'requester_document_type' => 'dni',
            'requester_document_number' => '45678912',
            'detail' => 'Quiero saber qué datos personales tienen sobre mí.',
        ], $over);
    }

    public function test_form_shows_responsible_and_fields(): void
    {
        $this->get('/datos-personales')->assertOk()
            ->assertSee('Solicitud de datos personales')
            ->assertSee('Soluciones Creativas SAC')
            ->assertSee('20600000001')
            ->assertSee('name="request_type"', false)
            ->assertSee('name="website"', false);
    }

    public function test_privacy_policy_links_to_form(): void
    {
        $this->get('/politica-de-privacidad')->assertOk()->assertSee('/datos-personales', false);
    }

    public function test_valid_submission_registers_request_and_shows_constancia(): void
    {
        $this->post('/datos-personales', $this->payload())
            ->assertOk()
            ->assertSee('Recibimos tu solicitud');

        $record = PrivacyRequest::query()->firstOrFail();
        $this->assertSame($this->operatorId, $record->organization_id);
        $this->assertSame('access', $record->request_type);
        $this->assertSame('juan@example.com', $record->requester_email);
        $this->assertSame('dni', $record->requester_document_type);
        $this->assertSame('45678912', $record->requester_document_number);
        $this->assertSame('received', $record->status);
        $this->assertNotNull($record->due_at);
        $this->assertDatabaseHas('tickets', ['id' => $record->ticket_id, 'organization_id' => $this->operatorId, 'channel' => 'web_form']);

        // La constancia muestra el código de ESTA segunda solicitud. La identificamos por su
        // número de documento (estable), no por orderByDesc('created_at'): RefreshDatabase corre
        // el test en una sola transacción, así que ambas filas comparten created_at y el orden por
        // fecha sería no determinista.
        $second = $this->post('/datos-personales', $this->payload(['requester_document_number' => '11111111']))->assertOk();
        $secondCode = PrivacyRequest::query()->where('requester_document_number', '11111111')->value('code');
        $second->assertSee($secondCode);
    }

    public function test_missing_required_fields_redirect_with_errors(): void
    {
        $this->from('/datos-personales')
            ->post('/datos-personales', $this->payload(['requester_name' => '', 'detail' => '']))
            ->assertRedirect('/datos-personales')
            ->assertSessionHasErrors(['requester_name', 'detail']);

        $this->assertDatabaseCount('privacy_requests', 0);
    }

    public function test_invalid_request_type_is_rejected(): void
    {
        $this->from('/datos-personales')
            ->post('/datos-personales', $this->payload(['request_type' => 'delete_everything']))
            ->assertRedirect('/datos-personales')
            ->assertSessionHasErrors('request_type');
    }

    public function test_honeypot_blocks_bots_silently(): void
    {
        $this->from('/datos-personales')
            ->post('/datos-personales', $this->payload(['website' => 'http://spam.example']))
            ->assertRedirect('/datos-personales')
            ->assertSessionHasErrors('detail');

        $this->assertDatabaseCount('privacy_requests', 0);
    }

    public function test_request_is_scoped_to_operator_organization(): void
    {
        $this->post('/datos-personales', $this->payload())->assertOk();

        $other = Organization::query()->create(['name' => 'Otro inquilino', 'slug' => 'otro-inquilino', 'country' => 'PE']);
        app(CurrentOrganization::class)->set((string) $other->id);
        $this->assertSame(0, PrivacyRequest::query()->count());

        app(CurrentOrganization::class)->set($this->operatorId);
        $this->assertSame(1, PrivacyRequest::query()->count());
    }
}
