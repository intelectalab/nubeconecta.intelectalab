<?php

declare(strict_types=1);

namespace Tests\Feature\Landing;

use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\LegalEntity;
use App\Modules\Identity\Models\Organization;
use App\Modules\Support\Models\Complaint;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Formulario público del Libro de Reclamaciones en la web comercial (landing Blade).
 * Reutiliza ComplaintRegistrar; la marca y la organización se fijan en el servidor.
 */
final class LandingComplaintTest extends IdentityTestCase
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
            'complaint_type' => 'claim',
            'consumer_name' => 'Juan Pérez',
            'consumer_document_type' => 'dni',
            'consumer_document_number' => '45678912',
            'consumer_address' => 'Av. Siempre Viva 123, Lima',
            'consumer_email' => 'juan@example.com',
            'consumer_phone' => '+51987654321',
            'service_description' => 'Plan de hosting',
            'detail' => 'El servicio estuvo caído tres días.',
            'consumer_request' => 'Pido la compensación del tiempo perdido.',
        ], $over);
    }

    public function test_form_shows_provider_and_fields(): void
    {
        $this->get('/libro-de-reclamaciones')->assertOk()
            ->assertSee('Libro de Reclamaciones')
            ->assertSee('Soluciones Creativas SAC')
            ->assertSee('20600000001')
            ->assertSee('Tipo de documento')
            ->assertSee('name="complaint_type"', false);
    }

    public function test_valid_submission_registers_complaint_and_shows_constancia(): void
    {
        $response = $this->post('/libro-de-reclamaciones', $this->payload(['amount' => '150.50', 'currency' => 'PEN']))
            ->assertOk()
            ->assertSee('Recibimos tu reclamo')
            ->assertSee('NUBECONECTA-000001');

        $this->assertDatabaseHas('complaints', [
            'organization_id' => $this->operatorId,
            'code' => 'NUBECONECTA-000001',
            'complaint_type' => 'claim',
            'consumer_email' => 'juan@example.com',
            'amount_minor' => 15050,
            'currency' => 'PEN',
            'status' => 'received',
            'is_test' => false,
        ]);
        // Abre el ticket interno del Libro (RN-LRC) en la organización operadora.
        $complaint = Complaint::query()->where('code', 'NUBECONECTA-000001')->firstOrFail();
        $this->assertDatabaseHas('tickets', ['id' => $complaint->ticket_id, 'type' => 'complaint', 'organization_id' => $this->operatorId]);
        // No guarda datos personales en claro de la IP.
        $this->assertNotNull($complaint->ip_hash);
    }

    public function test_missing_required_fields_redirect_with_errors(): void
    {
        $this->from('/libro-de-reclamaciones')
            ->post('/libro-de-reclamaciones', $this->payload(['consumer_name' => '', 'detail' => '']))
            ->assertRedirect('/libro-de-reclamaciones')
            ->assertSessionHasErrors(['consumer_name', 'detail']);

        $this->assertDatabaseCount('complaints', 0);
    }

    public function test_minor_requires_guardian(): void
    {
        $this->from('/libro-de-reclamaciones')
            ->post('/libro-de-reclamaciones', $this->payload(['is_minor' => '1']))
            ->assertRedirect('/libro-de-reclamaciones')
            ->assertSessionHasErrors('guardian_name');

        $this->assertDatabaseCount('complaints', 0);
    }

    public function test_honeypot_blocks_bots_silently(): void
    {
        $this->from('/libro-de-reclamaciones')
            ->post('/libro-de-reclamaciones', $this->payload(['website' => 'http://spam.example']))
            ->assertRedirect('/libro-de-reclamaciones')
            ->assertSessionHasErrors('detail');

        $this->assertDatabaseCount('complaints', 0);
    }

    public function test_currency_required_when_amount_present(): void
    {
        $this->from('/libro-de-reclamaciones')
            ->post('/libro-de-reclamaciones', $this->payload(['amount' => '100']))
            ->assertRedirect('/libro-de-reclamaciones')
            ->assertSessionHasErrors('currency');
    }
}
