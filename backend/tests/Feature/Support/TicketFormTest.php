<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Modules\Notifications\Mail\NotificationMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;

/** Alta rápida, vínculos, tarea y bandeja de tickets (P-HLP-01 a P-HLP-03, RN-HLP-010) y aviso real del correo. */
final class TicketFormTest extends SalesFlowTestCase
{
    private function contact(string $customer, ?string $email = 'ana@cliente.test'): string
    {
        return $this->postJson("/api/v1/admin/customers/{$customer}/contacts", ['name' => 'Ana', 'email' => $email, 'is_primary' => true])->assertCreated()->json('data.id');
    }

    private function service(): string
    {
        $this->approvedOrder(items: [['plan_id' => $this->monthly, 'quantity' => 1]]);

        return (string) DB::table('services')->where('customer_id', $this->rucCustomer)->value('id');
    }

    /** @param array<string, mixed> $extra */
    private function ticket(array $extra = []): array
    {
        return $this->postJson('/api/v1/admin/tickets', $extra + ['customer_id' => $this->rucCustomer, 'channel' => 'phone', 'type' => 'incident', 'subject' => 'Sin correo'])->assertCreated()->json('data');
    }

    public function test_full_form_is_saved_and_description_is_not_a_first_response(): void
    {
        $contact = $this->contact($this->rucCustomer);
        $service = $this->service();
        $ticket = $this->ticket(['contact_id' => $contact, 'service_id' => $service, 'priority' => 'high', 'description' => 'No llegan correos desde ayer.']);

        $detail = $this->getJson('/api/v1/admin/tickets/'.$ticket['id'])->assertOk()->json('data');
        $this->assertSame(['high', 'Ana', null], [$detail['priority'], $detail['contact']['name'], $detail['first_responded_at']]);
        $this->assertSame(['No llegan correos desde ayer.', 'customer', false], [$detail['messages'][0]['body'], $detail['messages'][0]['author_type'], $detail['messages'][0]['is_internal']]);
        $links = $this->getJson("/api/v1/admin/tickets/{$ticket['id']}/links")->assertOk()->json('data');
        $this->assertSame([['service', $service]], array_map(fn ($l) => [$l['linkable_type'], $l['linkable_id']], $links));
    }

    public function test_service_and_contact_of_another_customer_are_rejected_without_leaving_a_ticket(): void
    {
        $service = $this->service();
        $foreign = $this->contact($this->rucCustomer);
        $base = ['customer_id' => $this->dniCustomer, 'channel' => 'phone', 'subject' => 'X'];
        $this->assertProblem($this->postJson('/api/v1/admin/tickets', $base + ['service_id' => $service]), 422, 'validation_failed');
        $this->assertProblem($this->postJson('/api/v1/admin/tickets', $base + ['contact_id' => $foreign]), 422, 'validation_failed');
        $this->assertSame(0, DB::table('tickets')->count());
    }

    public function test_link_unlink_and_task_from_ticket(): void
    {
        $service = $this->service();
        $ticket = $this->ticket(['priority' => 'critical']);
        $url = '/api/v1/admin/tickets/'.$ticket['id'];
        $this->postJson("{$url}/links", ['linkable_type' => 'service', 'linkable_id' => $service])->assertCreated();
        $this->postJson("{$url}/links", ['linkable_type' => 'service', 'linkable_id' => $service])->assertCreated(); // repetir no duplica
        $task = $this->postJson("{$url}/create-task")->assertCreated()->json('data');
        $row = DB::table('tasks')->where('id', $task['id'])->first();
        $this->assertSame(['ticket', $ticket['id'], 'critical', $service, $this->rucCustomer], [$row->source_type, $row->source_id, $row->priority, $row->service_id, $row->customer_id]);

        $links = $this->getJson("{$url}/links")->assertOk()->assertJsonCount(2, 'data')->json('data');
        $this->deleteJson("{$url}/links/".$links[0]['id'])->assertNoContent();
        $this->deleteJson("{$url}/links/".$links[1]['id'])->assertNotFound(); // la tarea no se desvincula a mano
        $this->assertSame(1, DB::table('ticket_links')->count());

        $this->actAs($this->makeUser(['sales'], mfa: true));
        $this->postJson("{$url}/links", ['linkable_type' => 'service', 'linkable_id' => $service])->assertForbidden();
    }

    public function test_inbox_orders_by_priority_and_due_date_and_paginates_with_filters(): void
    {
        $low = $this->ticket(['priority' => 'low', 'subject' => 'baja'])['id'];
        $late = $this->ticket(['priority' => 'high', 'subject' => 'alta tarde'])['id'];
        $soon = $this->ticket(['priority' => 'high', 'subject' => 'alta pronto', 'channel' => 'email'])['id'];
        $critical = $this->ticket(['priority' => 'critical', 'subject' => 'crítica'])['id'];
        DB::table('tickets')->where('id', $late)->update(['resolution_due_at' => now()->addDays(3)]);
        DB::table('tickets')->where('id', $soon)->update(['resolution_due_at' => now()->addHour()]);

        $seen = [];
        $cursor = null;
        do {
            $page = $this->getJson('/api/v1/admin/tickets?page[size]=1'.($cursor ? '&page[cursor]='.urlencode($cursor) : ''))->assertOk();
            $seen[] = $page->json('data.0.id');
            $cursor = $page->json('meta.next_cursor');
        } while ($cursor !== null && count($seen) < 10);
        $this->assertSame([$critical, $soon, $late, $low], $seen);

        $this->getJson('/api/v1/admin/tickets?channel=email')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $soon);
        $this->getJson('/api/v1/admin/tickets?q=tarde')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $late);
        $this->getJson('/api/v1/admin/tickets?q='.urlencode('%'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/tickets?sort=-created_at')->assertOk()->assertJsonCount(4, 'data');
    }

    public function test_internal_note_does_not_stop_sla_and_reply_reports_what_happened_with_the_email(): void
    {
        Mail::fake();
        DB::table('customers')->where('id', $this->rucCustomer)->update(['email' => null]);
        $ticket = $this->ticket();
        $url = "/api/v1/admin/tickets/{$ticket['id']}/messages";
        $this->postJson($url, ['channel' => 'internal', 'is_internal' => true, 'body' => 'Nota'])->assertCreated()->assertJsonPath('meta.email.status', 'not_applicable');
        $this->assertNull(DB::table('tickets')->where('id', $ticket['id'])->value('first_responded_at'));

        $this->postJson($url, ['channel' => 'email', 'body' => 'Hola'])->assertCreated()->assertJsonPath('meta.email.status', 'no_recipient');
        Mail::assertNothingQueued();
        $this->assertNotNull(DB::table('tickets')->where('id', $ticket['id'])->value('first_responded_at'));

        DB::table('customers')->where('id', $this->rucCustomer)->update(['email' => 'ficha@cliente.test']);
        $this->postJson($url, ['channel' => 'email', 'body' => 'Hola'])->assertCreated()->assertJsonPath('meta.email', ['status' => 'queued', 'to' => 'ficha@cliente.test']);
        Mail::assertQueued(NotificationMail::class, 1);
    }
}
