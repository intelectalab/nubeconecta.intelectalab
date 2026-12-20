<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Models\User;
use App\Modules\Notifications\Mail\CompanyInboxMail;
use App\Modules\Sales\Services\LeadService;
use App\Modules\WebConnector\Jobs\RouteWebFormSubmission;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** Derivación de envíos de formulario a prospecto/ticket/correo (M-WCN §7.7, RouteWebFormSubmission). */
final class RouteWebFormSubmissionTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const FORMS = '/api/v1/admin/web-connector/forms';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
        Mail::fake();
    }

    private function brand(): string
    {
        $entity = DB::table('legal_entities')->value('id')
            ?? $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');

        return $this->postJson('/api/v1/admin/brands', ['code' => 'marca-rt', 'name' => 'MARCA-RT', 'portal_domain' => 'portal.marca-rt.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
    }

    private function form(string $brand, string $code, string $destination, array $extra = []): string
    {
        return $this->postJson(self::FORMS, array_merge([
            'brand_id' => $brand, 'code' => $code, 'name' => 'Formulario '.$code, 'destination' => $destination,
            'consent_required' => false, 'status' => 'active', 'success_message' => ['es' => '¡Gracias!'],
            'fields' => [
                ['key' => 'nombre', 'label' => ['es' => 'Nombre'], 'field_type' => 'text', 'is_required' => true, 'maps_to' => 'name'],
                ['key' => 'correo', 'label' => ['es' => 'Correo'], 'field_type' => 'email', 'is_required' => true, 'maps_to' => 'email'],
            ],
        ], $extra))->assertCreated()->json('data.id');
    }

    private function submission(string $formId, string $brand, array $payload): string
    {
        $org = (string) DB::table('web_forms')->where('id', $formId)->value('organization_id');
        $id = (string) Str::uuid();
        DB::table('web_form_submissions')->insert([
            'id' => $id, 'organization_id' => $org, 'web_form_id' => $formId, 'brand_id' => $brand,
            'idempotency_key' => (string) Str::uuid(), 'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'status' => 'received',
        ]);

        return $id;
    }

    private function orgOf(string $formId): string
    {
        return (string) DB::table('web_forms')->where('id', $formId)->value('organization_id');
    }

    /** Siembra los canales del CRM (idempotente) y devuelve uno válido para el formulario. */
    private function leadChannel(): string
    {
        app(LeadService::class)->ensureDefaults();

        return (string) DB::table('lead_channels')->where('organization_id', (string) $this->admin->organization_id)->value('id');
    }

    public function test_lead_destination_creates_lead_and_marks_routed(): void
    {
        $brand = $this->brand();
        $form = $this->form($brand, 'interes', 'lead', ['lead_channel_id' => $this->leadChannel()]);
        $sub = $this->submission($form, $brand, ['name' => 'Ada Lovelace', 'email' => 'ada@cliente.test', 'phone' => '999', 'message' => 'Quiero el plan Pro']);

        RouteWebFormSubmission::dispatchSync($this->orgOf($form), $sub);

        $lead = DB::table('leads')->where('organization_id', $this->orgOf($form))->where('email', 'ada@cliente.test')->first();
        $this->assertNotNull($lead, 'debe crear el prospecto');

        $row = DB::table('web_form_submissions')->where('id', $sub)->first();
        $this->assertSame('routed', $row->status);
        $this->assertSame($lead->id, $row->lead_id);
        $this->assertNotNull($row->routed_at);
    }

    public function test_ticket_destination_creates_web_form_ticket(): void
    {
        $brand = $this->brand();
        $form = $this->form($brand, 'soporte', 'ticket', ['ticket_type' => 'request']);
        $sub = $this->submission($form, $brand, ['name' => 'Grace Hopper', 'email' => 'grace@cliente.test', 'message' => 'No carga mi panel']);

        RouteWebFormSubmission::dispatchSync($this->orgOf($form), $sub);

        $row = DB::table('web_form_submissions')->where('id', $sub)->first();
        $this->assertSame('routed', $row->status);
        $this->assertNotNull($row->ticket_id, 'debe crear el ticket');

        $ticket = DB::table('tickets')->where('id', $row->ticket_id)->first();
        $this->assertNotNull($ticket);
        $this->assertSame('web_form', $ticket->channel);
    }

    public function test_email_destination_sends_mail_and_marks_routed(): void
    {
        $brand = $this->brand();
        $form = $this->form($brand, 'contacto', 'email', ['notify_email' => 'web@marca-rt.test']);
        $sub = $this->submission($form, $brand, ['name' => 'Alan Turing', 'email' => 'alan@cliente.test', 'message' => 'Hola']);

        RouteWebFormSubmission::dispatchSync($this->orgOf($form), $sub);

        Mail::assertQueued(CompanyInboxMail::class, fn (CompanyInboxMail $m) => $m->hasTo('web@marca-rt.test'));

        $row = DB::table('web_form_submissions')->where('id', $sub)->first();
        $this->assertSame('routed', $row->status);
        $this->assertNotNull($row->emailed_at);
    }

    public function test_is_idempotent_and_does_not_duplicate(): void
    {
        $brand = $this->brand();
        $form = $this->form($brand, 'interes2', 'lead', ['lead_channel_id' => $this->leadChannel()]);
        $sub = $this->submission($form, $brand, ['name' => 'Edsger', 'email' => 'edsger@cliente.test', 'message' => 'x']);
        $org = $this->orgOf($form);

        RouteWebFormSubmission::dispatchSync($org, $sub);
        RouteWebFormSubmission::dispatchSync($org, $sub); // segunda vez: ya routed → no-op

        $this->assertSame(1, DB::table('leads')->where('organization_id', $org)->where('email', 'edsger@cliente.test')->count());
    }
}
