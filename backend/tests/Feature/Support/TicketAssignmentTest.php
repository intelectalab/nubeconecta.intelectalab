<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Models\User;
use App\Modules\Notifications\Models\UserNotification;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Services\TicketAssignment;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Historia 88 — Asignación por departamento (RN-HLP-013/014).
 */
final class TicketAssignmentTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const PASSWORD = 'Clave-Fuerte-2026';

    private User $admin;
    private string $org;
    private string $brand;
    private string $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $this->org = $this->admin->organization_id;
        $this->actAs($this->admin);

        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad Asig SAC', 'tax_id' => '20000000091'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'asig', 'name' => 'Asig', 'portal_domain' => 'asig.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
        $this->customer = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'Cliente Asig SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20100070970',
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data.id');

        app(CurrentOrganization::class)->set($this->org);
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }

    /** @param list<string> $departments */
    private function supportIn(array $departments): User
    {
        $u = $this->makeUser(['support']);
        DB::table('users')->where('id', $u->id)->update(['helpdesk_departments' => json_encode($departments)]);

        return $u;
    }

    public function test_resolves_department_by_type(): void
    {
        $svc = app(TicketAssignment::class);
        // Mapa por defecto: billing->billing, request->support.
        $this->assertSame('billing', $svc->resolveDepartment('billing', $this->brand));
        $this->assertSame('support', $svc->resolveDepartment('request', $this->brand));
    }

    public function test_resolves_null_for_unknown_department(): void
    {
        // Un tipo mapeado a un departamento que no existe no enruta.
        DB::table('settings')->updateOrInsert(
            ['organization_id' => $this->org, 'key' => 'helpdesk.assignment.department_by_type', 'scope_type' => 'global', 'scope_id' => null],
            ['value' => json_encode(['request' => 'nope']), 'version' => 1, 'updated_at' => now()],
        );
        $this->assertNull(app(TicketAssignment::class)->resolveDepartment('request', $this->brand));
    }

    public function test_least_loaded_picks_user_with_fewest_open(): void
    {
        $busy = $this->supportIn(['support']);
        $free = $this->supportIn(['support']);
        $this->seedTicket($busy->id);
        $this->seedTicket($busy->id);

        $ticket = $this->freshTicket('support');
        app(TicketAssignment::class)->autoAssign($ticket);

        $this->assertSame($free->id, $ticket->assignee_id);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'assignee_id' => $free->id]);
    }

    public function test_round_robin_picks_least_recently_assigned(): void
    {
        DB::table('settings')->updateOrInsert(
            ['organization_id' => $this->org, 'key' => 'helpdesk.assignment.mode', 'scope_type' => 'global', 'scope_id' => null],
            ['value' => json_encode('round_robin'), 'version' => 1, 'updated_at' => now()],
        );
        $waited = $this->supportIn(['support']);
        $recent = $this->supportIn(['support']);
        // $recent recibió un ticket hace poco; $waited hace mucho → le toca a $waited.
        $this->seedTicket($waited->id, now()->subDays(10));
        $this->seedTicket($recent->id, now()->subMinute());

        $ticket = $this->freshTicket('support');
        app(TicketAssignment::class)->autoAssign($ticket);

        $this->assertSame($waited->id, $ticket->assignee_id);
    }

    public function test_manual_mode_does_not_assign(): void
    {
        DB::table('settings')->updateOrInsert(
            ['organization_id' => $this->org, 'key' => 'helpdesk.assignment.mode', 'scope_type' => 'global', 'scope_id' => null],
            ['value' => json_encode('manual'), 'version' => 1, 'updated_at' => now()],
        );
        $this->supportIn(['support']);

        $ticket = $this->freshTicket('support');
        app(TicketAssignment::class)->autoAssign($ticket);

        $this->assertNull($ticket->assignee_id);
    }

    public function test_no_candidates_leaves_unassigned_and_alerts(): void
    {
        $watcher = $this->makeUser([]);
        DB::table('settings')->updateOrInsert(
            ['organization_id' => $this->org, 'key' => 'helpdesk.sla.alert_recipients', 'scope_type' => 'global', 'scope_id' => null],
            ['value' => json_encode([$watcher->id]), 'version' => 1, 'updated_at' => now()],
        );

        $ticket = $this->freshTicket('support'); // nadie en el departamento
        app(TicketAssignment::class)->autoAssign($ticket);

        $this->assertNull($ticket->assignee_id);
        $this->assertSame(1, UserNotification::query()->where('user_id', $watcher->id)->where('type', 'ticket.unassigned')->count());
        $this->assertDatabaseHas('audit_events', ['entity_id' => $ticket->id, 'action' => 'ticket.assignment.no_candidates']);
    }

    public function test_never_reassigns_a_ticket_with_assignee(): void
    {
        $preset = $this->supportIn(['support']);
        $this->supportIn(['support']); // otro candidato con menos carga
        $ticket = $this->freshTicket('support');
        $ticket->assignee_id = $preset->id;
        DB::table('tickets')->where('id', $ticket->id)->update(['assignee_id' => $preset->id]);

        app(TicketAssignment::class)->autoAssign($ticket);

        $this->assertSame($preset->id, $ticket->assignee_id);
    }

    public function test_api_create_routes_and_auto_assigns(): void
    {
        $agent = $this->supportIn(['support']);

        $data = $this->postJson('/api/v1/admin/tickets', [
            'brand_id' => $this->brand, 'customer_id' => $this->customer, 'channel' => 'portal',
            'subject' => 'Necesito ayuda', 'type' => 'request',
        ])->assertCreated()->json('data');

        $this->assertSame('support', $data['department']);
        $this->assertSame($agent->id, $data['assignee_id']);
    }

    public function test_user_rejects_invalid_helpdesk_department(): void
    {
        $this->postJson('/api/v1/admin/users', [
            'name' => 'Agente X', 'email' => 'agente.x@asig.test', 'type' => 'staff',
            'password' => self::PASSWORD, 'helpdesk_departments' => ['marketing'],
        ])->assertStatus(422);

        $ok = $this->postJson('/api/v1/admin/users', [
            'name' => 'Agente Y', 'email' => 'agente.y@asig.test', 'type' => 'staff',
            'password' => self::PASSWORD, 'helpdesk_departments' => ['support'],
        ])->assertCreated();
        $this->assertSame(['support'], $ok->json('data.helpdesk_departments'));
    }

    private function freshTicket(string $department): Ticket
    {
        return Ticket::query()->create([
            'number' => $this->nextNumber(), 'brand_id' => $this->brand, 'customer_id' => $this->customer,
            'channel' => 'portal', 'type' => 'request', 'priority' => 'medium', 'subject' => 'Sin asignar',
            'department' => $department,
        ]);
    }

    private function seedTicket(string $assigneeId, ?Carbon $createdAt = null): void
    {
        $t = Ticket::query()->create([
            'number' => $this->nextNumber(), 'brand_id' => $this->brand, 'channel' => 'portal', 'type' => 'request',
            'priority' => 'medium', 'subject' => 'Carga', 'department' => 'support', 'assignee_id' => $assigneeId,
        ]);
        if ($createdAt !== null) {
            DB::table('tickets')->where('id', $t->id)->update(['created_at' => $createdAt]);
        }
    }

    private function nextNumber(): string
    {
        DB::table('code_sequences')->insertOrIgnore(['organization_id' => $this->org, 'entity' => 'ticket', 'prefix' => 'TCK', 'padding' => 6, 'next_value' => 1]);

        return DB::selectOne('select hub_next_code(?, ?) as code', [$this->org, 'ticket'])->code;
    }
}
