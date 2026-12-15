<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Notifications\Mail\CompanyInboxMail;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketMessage;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

final class PortalTicketTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $admin;

    private string $brand;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actAs($this->admin);
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad Tickets SAC', 'tax_id' => '20000000091'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'portal-ticket-test', 'name' => 'Portal Ticket Test', 'portal_domain' => 'tickets.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
    }

    public function test_customer_can_create_ticket_and_cannot_inject_server_fields(): void
    {
        $customer = $this->createCustomer('Cliente Ticket A SAC', '20100070970');
        $contact = $this->createPortalContact($customer['id'], 'Contacto Ticket A', 'ticket-a@cliente.test');
        $other = $this->createCustomer('Cliente Ticket B SAC', '20000000028');

        $this->actAs($contact['user']);
        $response = $this->postJson('/api/v1/portal/tickets', [
            'subject' => 'No puedo acceder', 'body' => 'Necesito ayuda.', 'type' => 'incident',
            'customer_id' => $other['id'], 'contact_id' => (string) Str::uuid(), 'status' => 'closed',
            'assignee_id' => (string) Str::uuid(), 'is_internal' => true, 'channel' => 'internal', 'number' => 'TIC-999999',
        ])->assertCreated()->assertJsonPath('data.status', 'new')->assertJsonPath('data.type', 'incident');

        $ticket = Ticket::query()->findOrFail($response->json('data.id'));
        $this->assertSame($customer['id'], $ticket->customer_id);
        $this->assertSame($contact['id'], $ticket->contact_id);
        $this->assertSame('portal', $ticket->channel);
        $this->assertSame('new', $ticket->status);
        $this->assertNotSame('TIC-999999', $ticket->number);
        $message = $ticket->messages()->firstOrFail();
        $this->assertSame($contact['id'], $message->author_contact_id);
        $this->assertSame('customer', $message->author_type);
        $this->assertFalse($message->is_internal);
        $this->assertSame('portal', $message->channel);
    }

    public function test_list_show_and_reply_are_scoped_and_internal_notes_are_hidden(): void
    {
        $customerA = $this->createCustomer('Cliente Ticket C SAC', '20100070988');
        $contactA = $this->createPortalContact($customerA['id'], 'Contacto Ticket C', 'ticket-c@cliente.test');
        $customerB = $this->createCustomer('Cliente Ticket D SAC', '20000000036');
        $foreignTicket = $this->makeTicket($customerB['id'], null, 'Ticket privado de otro cliente');
        $ownTicket = $this->makeTicket($customerA['id'], $contactA['id'], 'Ticket propio');
        TicketMessage::query()->create(['ticket_id' => $ownTicket->id, 'author_type' => 'staff', 'channel' => 'internal', 'body' => 'Nota interna confidencial', 'is_internal' => true]);
        TicketMessage::query()->create(['ticket_id' => $ownTicket->id, 'author_type' => 'staff', 'channel' => 'email', 'body' => 'Respuesta visible de soporte', 'is_internal' => false]);

        $this->actAs($contactA['user']);
        $list = $this->getJson('/api/v1/portal/tickets?customer_id='.$customerB['id'])->assertOk();
        $this->assertSame([$ownTicket->id], array_column($list->json('data'), 'id'));
        $this->assertStringNotContainsString('assignee_id', json_encode($list->json('data')));
        $this->assertStringNotContainsString('sla_', json_encode($list->json('data')));

        $show = $this->getJson('/api/v1/portal/tickets/'.$ownTicket->id)->assertOk();
        $this->assertStringNotContainsString('Nota interna confidencial', json_encode($show->json()));
        $this->assertSame(['Respuesta visible de soporte'], array_column($show->json('data.messages'), 'body'));
        $this->assertSame('Soporte', $show->json('data.messages.0.author'));
        $this->assertArrayNotHasKey('is_internal', $show->json('data.messages.0'));
        $this->assertArrayNotHasKey('assignee_id', $show->json('data'));
        $this->assertArrayNotHasKey('contact_id', $show->json('data'));
        $this->assertArrayNotHasKey('customer_id', $show->json('data'));
        $this->assertSame(404, $this->getJson('/api/v1/portal/tickets/'.$foreignTicket->id)->getStatusCode());

        $reply = $this->postJson('/api/v1/portal/tickets/'.$ownTicket->id.'/messages', [
            'body' => 'Sigo necesitando ayuda.', 'author_type' => 'staff', 'is_internal' => true, 'channel' => 'internal',
        ])->assertCreated();
        $this->assertSame('Tú', $reply->json('data.author'));
        $this->assertArrayNotHasKey('is_internal', $reply->json('data'));
        $created = TicketMessage::query()->findOrFail($reply->json('data.id'));
        $this->assertSame('customer', $created->author_type);
        $this->assertSame($contactA['id'], $created->author_contact_id);
        $this->assertFalse($created->is_internal);
        $this->assertSame('portal', $created->channel);
        $this->assertSame(404, $this->postJson('/api/v1/portal/tickets/'.$foreignTicket->id.'/messages', ['body' => 'No autorizado'])->getStatusCode());
    }

    public function test_ticket_show_exposes_only_customer_attachments(): void
    {
        Storage::fake('local');
        config(['hub.files.disk' => 'local', 'hub.files.max_bytes' => 10 * 1024 * 1024]);

        $customer = $this->createCustomer('Cliente Ticket E SAC', '20100070970');
        $contact = $this->createPortalContact($customer['id'], 'Contacto Ticket E', 'ticket-e@cliente.test');

        $this->actAs($contact['user']);
        $ticket = $this->postJson('/api/v1/portal/tickets', ['subject' => 'Con adjunto'])->assertCreated()->json('data.id');

        // El cliente sube su adjunto (el backend fuerza visibility=customer).
        $customerFile = $this->post('/api/v1/portal/files', [
            'file' => UploadedFile::fake()->image('captura.png'),
            'attachable_type' => 'ticket', 'attachable_id' => $ticket,
        ])->assertCreated()->json('data.id');

        // El staff adjunta un archivo interno al mismo ticket.
        $this->actAs($this->admin);
        $this->post('/api/v1/admin/files', [
            'file' => UploadedFile::fake()->create('interno.pdf', 50, 'application/pdf'),
            'attachable_type' => 'ticket', 'attachable_id' => $ticket, 'visibility' => 'internal',
        ])->assertCreated();

        // El cliente ve solo su adjunto, sin campos internos ni el archivo interno.
        $this->actAs($contact['user']);
        $show = $this->getJson('/api/v1/portal/tickets/'.$ticket)->assertOk();
        $this->assertSame([$customerFile], array_column($show->json('data.attachments'), 'id'));
        $this->assertStringNotContainsString('interno.pdf', json_encode($show->json()));
        $this->assertArrayNotHasKey('visibility', $show->json('data.attachments.0'));
        $this->assertArrayNotHasKey('scan_status', $show->json('data.attachments.0'));
        $this->assertArrayNotHasKey('path', $show->json('data.attachments.0'));
    }

    public function test_new_ticket_and_customer_reply_notify_the_company_inbox(): void
    {
        Mail::fake();
        config(['hub.support.company_inbox' => 'empresa@nube.test']);

        $customer = $this->createCustomer('Cliente Aviso SAC', '20100070970');
        $contact = $this->createPortalContact($customer['id'], 'Contacto Aviso', 'aviso@cliente.test');

        $this->actAs($contact['user']);
        $ticket = $this->postJson('/api/v1/portal/tickets', ['subject' => 'Mi servicio está caído', 'body' => 'Urgente por favor.'])
            ->assertCreated()->json('data.id');

        // El alta del ticket avisa a la empresa, con reply-to al correo del cliente.
        Mail::assertQueued(CompanyInboxMail::class, fn (CompanyInboxMail $m): bool => $m->hasTo('empresa@nube.test')
            && $m->replyToAddress === 'aviso@cliente.test'
            && str_contains($m->subjectLine, 'Nuevo ticket'));

        // La respuesta del cliente también avisa a la empresa.
        $this->postJson('/api/v1/portal/tickets/'.$ticket.'/messages', ['body' => '¿Alguna novedad?'])->assertCreated();
        Mail::assertQueued(CompanyInboxMail::class, fn (CompanyInboxMail $m): bool => $m->hasTo('empresa@nube.test')
            && str_contains($m->subjectLine, 'Nueva respuesta del cliente'));

        $this->assertSame(2, Mail::queued(CompanyInboxMail::class)->count());
    }

    public function test_no_company_inbox_configured_sends_nothing(): void
    {
        Mail::fake();
        config(['hub.support.company_inbox' => null]);

        $customer = $this->createCustomer('Cliente Sin Buzón SAC', '20100070988');
        $contact = $this->createPortalContact($customer['id'], 'Contacto Sin Buzón', 'sinbuzon@cliente.test');

        $this->actAs($contact['user']);
        $this->postJson('/api/v1/portal/tickets', ['subject' => 'Consulta', 'body' => 'Hola.'])->assertCreated();

        Mail::assertNotQueued(CompanyInboxMail::class);
    }

    /** @return array<string, mixed> */
    private function createCustomer(string $name, string $taxId): array
    {
        return $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => $name, 'tax_id_type' => 'ruc', 'tax_id' => $taxId,
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data');
    }

    /** @return array{id: string, user: User} */
    private function createPortalContact(string $customerId, string $name, string $email): array
    {
        $id = $this->postJson("/api/v1/admin/customers/{$customerId}/contacts", [
            'name' => $name, 'email' => $email, 'roles' => ['administrative'], 'portal_role' => 'customer_admin',
        ])->assertCreated()->json('data.id');

        return ['id' => $id, 'user' => User::query()->findOrFail(Contact::query()->findOrFail($id)->user_id)];
    }

    public function test_state_filter_and_summary_group_tickets_across_all_pages(): void
    {
        $customer = $this->createCustomer('Cliente Estado SAC', '20100070996');
        $contact = $this->createPortalContact($customer['id'], 'Contacto Estado', 'estado@cliente.test');
        $other = $this->createCustomer('Cliente Ajeno SAC', '20000000044');

        $open1 = $this->makeTicket($customer['id'], $contact['id'], 'Abierto 1'); // new
        $open2 = $this->makeTicket($customer['id'], $contact['id'], 'Abierto 2');
        $open2->update(['status' => 'waiting_customer']);
        $this->makeTicket($customer['id'], $contact['id'], 'Resuelto')->update(['status' => 'resolved', 'resolved_at' => now()]);
        $this->makeTicket($customer['id'], $contact['id'], 'Cerrado')->update(['status' => 'closed', 'resolved_at' => now(), 'closed_at' => now()]);
        // Ticket resuelto de OTRO cliente: no debe contar ni aparecer.
        $this->makeTicket($other['id'], null, 'De otro cliente')->update(['status' => 'resolved', 'resolved_at' => now()]);

        $this->actAs($contact['user']);

        $open = $this->getJson('/api/v1/portal/tickets?state=open')->assertOk()->json('data');
        $this->assertCount(2, $open);
        $this->assertEqualsCanonicalizing([$open1->id, $open2->id], array_column($open, 'id'));
        foreach ($open as $ticket) {
            $this->assertNotContains($ticket['status'], ['resolved', 'closed']);
        }

        $closed = $this->getJson('/api/v1/portal/tickets?state=closed')->assertOk()->json('data');
        $this->assertCount(2, $closed);
        foreach ($closed as $ticket) {
            $this->assertContains($ticket['status'], ['resolved', 'closed']);
        }

        $this->assertCount(4, $this->getJson('/api/v1/portal/tickets?state=all')->assertOk()->json('data'));

        $this->getJson('/api/v1/portal/tickets/summary')->assertOk()
            ->assertJsonPath('data.all', 4)
            ->assertJsonPath('data.open', 2)
            ->assertJsonPath('data.closed', 2);
    }

    private function makeTicket(string $customerId, ?string $contactId, string $subject): Ticket
    {
        return Ticket::query()->create(['number' => 'TIC-'.Str::upper(Str::random(8)), 'customer_id' => $customerId, 'contact_id' => $contactId, 'channel' => 'portal', 'status' => 'new', 'priority' => 'medium', 'subject' => $subject]);
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }
}
