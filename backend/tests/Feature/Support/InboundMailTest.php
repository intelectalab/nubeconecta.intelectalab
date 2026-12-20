<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketMessage;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Correo entrante → ticket (webhook de Elastic Email).
 * Elastic Email envía los campos del correo como formulario (from_email, subject,
 * body_text, header_list, attN_name…) y protege el inbound solo con un token en la URL.
 */
final class InboundMailTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const SECRET = 'token-secreto-de-prueba-largo';

    private User $admin;

    private string $brand;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.support.inbound_mail.enabled' => true, 'hub.support.inbound_mail.secret' => self::SECRET]);
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad Inbound SAC', 'tax_id' => '20000000091'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'inbound', 'name' => 'Inbound Test', 'portal_domain' => 'inbound.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
    }

    /** @param array<string,mixed> $overrides */
    private function inbound(array $overrides = [], string $token = self::SECRET): TestResponse
    {
        $payload = array_merge([
            'from_email' => 'remitente@externo.test',
            'from_name' => 'Remitente Externo',
            'subject' => 'Necesito ayuda con mi hosting',
            'body_text' => 'Hola, mi sitio no carga desde ayer. ¿Pueden revisar?',
            'header_list' => 'Message-ID: <msg-'.uniqid('', true).'@externo.test>'."\r\n".'From: Remitente Externo <remitente@externo.test>',
        ], $overrides);

        return $this->post('/api/v1/webhooks/inbound-mail?token='.urlencode($token), $payload);
    }

    public function test_rejects_bad_token_and_disabled(): void
    {
        $this->inbound(token: 'token-malo')->assertStatus(401);

        config(['hub.support.inbound_mail.enabled' => false]);
        $this->inbound()->assertStatus(404);
    }

    public function test_new_email_from_unknown_sender_creates_ticket(): void
    {
        $res = $this->inbound()->assertOk()->assertJsonPath('status', 'created');

        $ticket = Ticket::query()->findOrFail($res->json('ticket_id'));
        $this->assertSame('email', $ticket->channel);
        $this->assertSame('Necesito ayuda con mi hosting', $ticket->subject);
        $this->assertNull($ticket->customer_id);
        $this->assertSame('remitente@externo.test', $ticket->custom['inbound_from'] ?? null);

        $message = TicketMessage::query()->where('ticket_id', $ticket->id)->firstOrFail();
        $this->assertSame('customer', $message->author_type);
        $this->assertSame('email', $message->channel);
        $this->assertStringContainsString('mi sitio no carga', $message->body);
    }

    public function test_verified_contact_reply_appends_and_reopens(): void
    {
        // Cliente + contacto conocido (se empareja por correo).
        $customerId = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'Cliente Conocido SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20100070970',
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data.id');
        $contact = new Contact(['name' => 'Juan Cliente', 'email' => 'juan@conocido.test', 'roles' => ['technical']]);
        $contact->customer_id = $customerId;
        $contact->save();

        // Abre su ticket por correo y lo cerramos.
        $ticketId = $this->inbound(['from_email' => 'juan@conocido.test'])->assertOk()->json('ticket_id');
        $number = Ticket::query()->findOrFail($ticketId)->number;
        Ticket::query()->whereKey($ticketId)->update(['status' => 'closed', 'resolved_at' => now(), 'closed_at' => now()]);

        // La respuesta del MISMO contacto sí se adjunta como mensaje del cliente y reabre el ticket.
        $res = $this->inbound(['from_email' => 'juan@conocido.test', 'subject' => 'Re: su ticket '.$number.' — sigue sin funcionar'])
            ->assertOk()
            ->assertJsonPath('status', 'appended')
            ->assertJsonPath('number', $number);
        $this->assertSame($ticketId, $res->json('ticket_id'));

        $ticket = Ticket::query()->findOrFail($ticketId);
        $this->assertSame('reopened', $ticket->status);
        $this->assertSame(1, $ticket->reopened_count);
        $this->assertNotNull($ticket->last_customer_activity_at);
        $this->assertSame(2, TicketMessage::query()->where('ticket_id', $ticketId)->where('author_type', 'customer')->count());
    }

    public function test_unverified_sender_with_ticket_number_does_not_inject_and_opens_new_ticket(): void
    {
        // Ticket de agente (sin cliente ni contacto), cerrado.
        $ticketId = $this->postJson('/api/v1/admin/tickets', ['brand_id' => $this->brand, 'channel' => 'email', 'subject' => 'Caso previo'])->assertCreated()->json('data.id');
        $number = Ticket::query()->findOrFail($ticketId)->number;
        Ticket::query()->whereKey($ticketId)->update(['status' => 'closed', 'resolved_at' => now(), 'closed_at' => now()]);

        // Un remitente desconocido que cita el número (correlativo adivinable) NO se inyecta ni lo
        // reabre: abre un ticket nuevo —sin vincular— que anota el número citado para revisión.
        $res = $this->inbound(['subject' => 'Re: Respuesta a su ticket '.$number.' — sigue sin funcionar'])
            ->assertOk()
            ->assertJsonPath('status', 'created');
        $this->assertNotSame($ticketId, $res->json('ticket_id'));

        $original = Ticket::query()->findOrFail($ticketId);
        $this->assertSame('closed', $original->status);
        $this->assertSame(0, $original->reopened_count);
        $this->assertSame(0, TicketMessage::query()->where('ticket_id', $ticketId)->count());

        $nuevo = Ticket::query()->findOrFail($res->json('ticket_id'));
        $this->assertSame($number, $nuevo->custom['inbound_referenced_ticket'] ?? null);
        $this->assertSame(1, TicketMessage::query()->where('ticket_id', $nuevo->id)->where('author_type', 'customer')->count());
    }

    public function test_known_contact_cannot_inject_into_another_customers_ticket(): void
    {
        // Cliente A con su ticket abierto por correo.
        $a = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'Cliente A SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20100070970',
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data.id');
        $ca = new Contact(['name' => 'Ana A', 'email' => 'ana@a.test', 'roles' => ['technical']]);
        $ca->customer_id = $a;
        $ca->save();
        $ticketA = $this->inbound(['from_email' => 'ana@a.test'])->assertOk()->json('ticket_id');
        $number = Ticket::query()->findOrFail($ticketA)->number;

        // Cliente B con su contacto (otro cliente distinto).
        $b = $this->postJson('/api/v1/admin/customers', [
            'type' => 'individual', 'legal_name' => 'Beto B', 'tax_id_type' => 'dni', 'tax_id' => '45600011',
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data.id');
        $cb = new Contact(['name' => 'Beto B', 'email' => 'beto@b.test', 'roles' => ['technical']]);
        $cb->customer_id = $b;
        $cb->save();

        // Beto, contacto de OTRO cliente, cita el número del ticket de Ana: no se inyecta;
        // abre su propio ticket (vinculado a su cliente).
        $res = $this->inbound(['from_email' => 'beto@b.test', 'subject' => 'Re: ticket '.$number])
            ->assertOk()
            ->assertJsonPath('status', 'created');
        $this->assertNotSame($ticketA, $res->json('ticket_id'));

        // El ticket de Ana no recibe el mensaje de Beto (sigue con su único mensaje del cliente);
        // el ticket nuevo es del cliente de Beto.
        $this->assertSame(1, TicketMessage::query()->where('ticket_id', $ticketA)->where('author_type', 'customer')->count());
        $this->assertSame($b, Ticket::query()->findOrFail($res->json('ticket_id'))->customer_id);
    }

    public function test_duplicate_message_id_is_ignored(): void
    {
        $header = 'Message-ID: <dup-unico-123@externo.test>';

        $this->inbound(['header_list' => $header])->assertOk()->assertJsonPath('status', 'created');
        $this->inbound(['header_list' => $header, 'body_text' => 'reenvío del mismo correo'])->assertOk()->assertJsonPath('status', 'duplicate');

        $this->assertSame(1, Ticket::query()->where('channel', 'email')->count());
    }

    public function test_known_sender_is_linked_to_its_customer_and_contact(): void
    {
        $customerId = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'Cliente Conocido SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20100070970',
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data.id');

        $contact = new Contact(['name' => 'Juan Cliente', 'email' => 'juan@conocido.test', 'roles' => ['technical']]);
        $contact->customer_id = $customerId;
        $contact->save();

        // El remitente llega en mayúsculas: el emparejamiento ignora may/min.
        $res = $this->inbound(['from_email' => 'JUAN@conocido.test'])->assertOk()->assertJsonPath('status', 'created');

        $ticket = Ticket::query()->findOrFail($res->json('ticket_id'));
        $this->assertSame($customerId, $ticket->customer_id);
        $this->assertSame($contact->id, $ticket->contact_id);

        $message = TicketMessage::query()->where('ticket_id', $ticket->id)->firstOrFail();
        $this->assertSame($contact->id, $message->author_contact_id);
    }
}
