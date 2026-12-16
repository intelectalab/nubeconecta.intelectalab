<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Modules\Customers\Models\Contact;
use App\Modules\Settings\Services\BusinessCalendar;
use App\Modules\Settings\Models\BusinessHour;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketMessage;
use App\Modules\Support\Services\TicketAutoReply;
use App\Shared\Organization\CurrentOrganization;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Historia 518 — Respuesta automática al recibir un ticket (RN-HLP-011/012).
 *
 * Con `helpdesk.auto_reply.enabled` activo para la marca y el canal en
 * `helpdesk.auto_reply.channels`, al crearse un ticket se agrega un mensaje
 * público del sistema con la plantilla `ticket.received` y, por correo, se envía.
 * No cuenta como primera respuesta, se envía una sola vez por ticket y nunca a
 * tickets del personal, de monitoreo ni a correos con `Auto-Submitted` != no.
 */
final class TicketAutoReplyTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const PASSWORD = 'Clave-Fuerte-2026';

    private string $org;
    private string $brand;
    private string $customer;
    private string $contact;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $this->org = $admin->organization_id;
        $this->flushSession();
        $this->actingAs($admin);
        app(CurrentOrganization::class)->set($this->org);

        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad Auto SAC', 'tax_id' => '20000000091'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'autoreply', 'name' => 'Auto Reply', 'portal_domain' => 'auto.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
        $this->customer = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'Cliente Auto SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20100070970',
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data.id');
        $contact = new Contact(['name' => 'Ana Cliente', 'email' => 'ana@cliente.test', 'is_primary' => true]);
        $contact->customer_id = $this->customer; // customer_id no es fillable
        $contact->save();
        $this->contact = $contact->id;
    }

    public function test_creates_public_system_message_and_does_not_count_as_first_response(): void
    {
        $ticket = $this->makeTicket('portal');

        app(TicketAutoReply::class)->sendFor($ticket);

        $messages = TicketMessage::query()->where('ticket_id', $ticket->id)->where('author_type', 'system')->get();
        $this->assertCount(1, $messages);
        $this->assertFalse((bool) $messages[0]->is_internal, 'La respuesta automática es un mensaje público.');
        $this->assertSame('portal', $messages[0]->channel);
        $this->assertStringContainsString($ticket->number, (string) $messages[0]->body);

        // No cuenta como primera respuesta: el SLA sigue corriendo.
        $this->assertNull($ticket->refresh()->first_responded_at);
    }

    public function test_email_channel_sends_notification_and_is_idempotent(): void
    {
        $ticket = $this->makeTicket('email');

        app(TicketAutoReply::class)->sendFor($ticket);
        app(TicketAutoReply::class)->sendFor($ticket); // segunda vez: no debe duplicar

        $this->assertSame(1, TicketMessage::query()->where('ticket_id', $ticket->id)->where('author_type', 'system')->count());
        $this->assertSame(1, DB::table('notification_deliveries')
            ->where('entity_type', 'ticket')->where('entity_id', $ticket->id)->count());
    }

    public function test_disabled_for_brand_creates_nothing(): void
    {
        $this->setBrandSetting('helpdesk.auto_reply.enabled', false);
        $ticket = $this->makeTicket('portal');

        app(TicketAutoReply::class)->sendFor($ticket);

        $this->assertSame(0, TicketMessage::query()->where('ticket_id', $ticket->id)->where('author_type', 'system')->count());
    }

    public function test_skips_channel_not_in_list(): void
    {
        // 'phone' no está en helpdesk.auto_reply.channels por defecto.
        $ticket = $this->makeTicket('phone');

        app(TicketAutoReply::class)->sendFor($ticket);

        $this->assertSame(0, TicketMessage::query()->where('ticket_id', $ticket->id)->where('author_type', 'system')->count());
    }

    public function test_not_sent_for_auto_submitted(): void
    {
        $ticket = $this->makeTicket('email');

        app(TicketAutoReply::class)->sendFor($ticket, autoSubmitted: true);

        $this->assertSame(0, TicketMessage::query()->where('ticket_id', $ticket->id)->where('author_type', 'system')->count());
        $this->assertSame(0, DB::table('notification_deliveries')->where('entity_id', $ticket->id)->count());
    }

    public function test_includes_out_of_hours_data_when_created_closed(): void
    {
        foreach (range(1, 5) as $weekday) {
            BusinessHour::query()->create(['calendar' => 'default', 'timezone' => 'America/Lima', 'weekday' => $weekday, 'opens_at' => '09:00', 'closes_at' => '18:00']);
        }
        Carbon::setTestNow('2026-11-08 15:00:00'); // sábado (fuera de horario): atención el lunes 10
        try {
            $ticket = $this->makeTicket('portal');
            app(TicketAutoReply::class)->sendFor($ticket);

            $body = (string) TicketMessage::query()->where('ticket_id', $ticket->id)->where('author_type', 'system')->value('body');
            $next = app(BusinessCalendar::class)->nextBusinessDay(CarbonImmutable::parse('2026-11-08 15:00:00'))->format('d/m/Y');
            $this->assertStringContainsString($next, $body, 'Fuera de horario debe indicar el próximo día hábil.');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_staff_panel_ticket_has_no_auto_reply(): void
    {
        // Un ticket creado por el personal desde el panel nunca dispara respuesta automática (RN-HLP-012).
        $id = $this->postJson('/api/v1/admin/tickets', ['brand_id' => $this->brand, 'customer_id' => $this->customer, 'channel' => 'portal', 'subject' => 'Creado por staff'])
            ->assertCreated()->json('data.id');

        $this->assertSame(0, TicketMessage::query()->where('ticket_id', $id)->where('author_type', 'system')->count());
    }

    private function makeTicket(string $channel): Ticket
    {
        DB::table('code_sequences')->insertOrIgnore(['organization_id' => $this->org, 'entity' => 'ticket', 'prefix' => 'TCK', 'padding' => 6, 'next_value' => 1]);
        $number = DB::selectOne('select hub_next_code(?, ?) as code', [$this->org, 'ticket'])->code;

        return Ticket::query()->create([
            'number' => $number,
            'brand_id' => $this->brand,
            'customer_id' => $this->customer,
            'contact_id' => $this->contact,
            'channel' => $channel,
            'type' => 'request',
            'priority' => 'medium',
            'subject' => 'No puedo entrar al panel',
        ]);
    }

    private function setBrandSetting(string $key, mixed $value): void
    {
        DB::table('settings')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'organization_id' => $this->org,
            'key' => $key,
            'scope_type' => 'brand',
            'scope_id' => $this->brand,
            'value' => json_encode($value, JSON_THROW_ON_ERROR),
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
