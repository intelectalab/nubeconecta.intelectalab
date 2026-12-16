<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Models\User;
use App\Modules\Notifications\Models\UserNotification;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Services\TicketCriticalAlert;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Historia 519 — Aviso inmediato de ticket crítico (RN-HLP-015).
 */
final class TicketCriticalAlertTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const PASSWORD = 'Clave-Fuerte-2026';

    private User $admin;
    private string $org;
    private string $brand;
    private string $customer;
    private User $assignee;
    private User $deptMember;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $this->org = $this->admin->organization_id;
        $this->actAs($this->admin);

        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad Crit SAC', 'tax_id' => '20000000091'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'critalert', 'name' => 'Crit Alert', 'portal_domain' => 'crit.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
        $this->customer = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'Cliente Crit SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20100070970',
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data.id');

        app(CurrentOrganization::class)->set($this->org);
        $this->assignee = $this->makeUser(['support']);
        $this->deptMember = $this->makeUser(['support']);
        DB::table('users')->where('id', $this->deptMember->id)->update(['helpdesk_departments' => json_encode(['support'])]);
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }

    public function test_critical_on_create_alerts_assignee_and_department_by_email_and_panel(): void
    {
        $ticket = $this->postJson('/api/v1/admin/tickets', [
            'brand_id' => $this->brand, 'customer_id' => $this->customer, 'channel' => 'portal',
            'subject' => 'Caída total del servicio', 'priority' => 'critical', 'department' => 'support',
            'assignee_id' => $this->assignee->id,
        ])->assertCreated()->json('data.id');

        // Panel (in-app) al responsable y a la persona del departamento.
        $this->assertSame(1, $this->panelAlerts($this->assignee->id));
        $this->assertSame(1, $this->panelAlerts($this->deptMember->id));
        // El actor (admin) no se avisa a sí mismo.
        $this->assertSame(0, $this->panelAlerts($this->admin->id));
        // Correo a ambos.
        $this->assertSame(2, DB::table('notification_deliveries')->where('event', 'ticket.critical')->where('entity_id', $ticket)->count());
    }

    public function test_escalation_to_critical_alerts(): void
    {
        $ticket = $this->postJson('/api/v1/admin/tickets', [
            'brand_id' => $this->brand, 'channel' => 'portal', 'subject' => 'Lento', 'priority' => 'high',
            'department' => 'support', 'assignee_id' => $this->assignee->id,
        ])->assertCreated()->json('data.id');
        $this->assertSame(0, $this->panelAlerts($this->assignee->id), 'Un ticket no crítico no avisa.');

        $this->patchJson("/api/v1/admin/tickets/{$ticket}", ['version' => 1, 'priority' => 'critical'])->assertOk();
        $this->assertSame(1, $this->panelAlerts($this->assignee->id));
        $this->assertSame(1, $this->panelAlerts($this->deptMember->id));
    }

    public function test_one_alert_per_transition_and_retry_does_not_duplicate(): void
    {
        $ticket = $this->makeCriticalTicket();
        $svc = app(TicketCriticalAlert::class);

        $svc->markTransition($ticket);
        $svc->alert($ticket);
        $svc->alert($ticket); // reintento con la misma secuencia: no duplica
        $this->assertSame(1, $this->panelAlerts($this->assignee->id));
        $this->assertSame(1, DB::table('notification_deliveries')->where('event', 'ticket.critical')->where('entity_id', $ticket->id)->count());

        // Bajó a alta y volvió a crítica: segundo aviso.
        $svc->markTransition($ticket);
        $svc->alert($ticket);
        $this->assertSame(2, $this->panelAlerts($this->assignee->id));
        $this->assertSame(2, DB::table('notification_deliveries')->where('event', 'ticket.critical')->where('entity_id', $ticket->id)->count());
    }

    public function test_disabled_for_brand_creates_no_alert(): void
    {
        DB::table('settings')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'organization_id' => $this->org,
            'key' => 'helpdesk.critical_alert.enabled', 'scope_type' => 'brand', 'scope_id' => $this->brand,
            'value' => json_encode(false), 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->postJson('/api/v1/admin/tickets', [
            'brand_id' => $this->brand, 'channel' => 'portal', 'subject' => 'Crítico apagado', 'priority' => 'critical',
            'department' => 'support', 'assignee_id' => $this->assignee->id,
        ])->assertCreated();

        $this->assertSame(0, $this->panelAlerts($this->assignee->id));
        $this->assertSame(0, $this->panelAlerts($this->deptMember->id));
    }

    public function test_non_critical_creates_no_alert(): void
    {
        $this->postJson('/api/v1/admin/tickets', [
            'brand_id' => $this->brand, 'channel' => 'portal', 'subject' => 'Consulta', 'priority' => 'medium',
            'department' => 'support', 'assignee_id' => $this->assignee->id,
        ])->assertCreated();

        $this->assertSame(0, UserNotification::query()->where('type', 'ticket.critical')->count());
    }

    public function test_extra_recipients_roles_and_users(): void
    {
        $extraUser = $this->makeUser([]);
        $financeUser = $this->makeUser(['finance']);
        // Un usuario por id y un rol por código (el seeder ya sembró el default global).
        DB::table('settings')->updateOrInsert(
            ['organization_id' => $this->org, 'key' => 'helpdesk.critical_alert.extra_recipients', 'scope_type' => 'global', 'scope_id' => null],
            ['value' => json_encode([$extraUser->id, 'finance']), 'version' => 1, 'updated_at' => now()],
        );

        $this->postJson('/api/v1/admin/tickets', [
            'brand_id' => $this->brand, 'channel' => 'portal', 'subject' => 'Crítico', 'priority' => 'critical',
        ])->assertCreated();

        $this->assertSame(1, $this->panelAlerts($extraUser->id), 'Destinatario extra por id.');
        $this->assertSame(1, $this->panelAlerts($financeUser->id), 'Destinatario extra por rol.');
    }

    private function makeCriticalTicket(): Ticket
    {
        DB::table('code_sequences')->insertOrIgnore(['organization_id' => $this->org, 'entity' => 'ticket', 'prefix' => 'TCK', 'padding' => 6, 'next_value' => 1]);
        $number = DB::selectOne('select hub_next_code(?, ?) as code', [$this->org, 'ticket'])->code;

        return Ticket::query()->create([
            'number' => $number, 'brand_id' => $this->brand, 'customer_id' => $this->customer,
            'channel' => 'portal', 'type' => 'incident', 'priority' => 'critical', 'subject' => 'Caída',
            'assignee_id' => $this->assignee->id, // solo responsable → un único destinatario
        ]);
    }

    private function panelAlerts(string $userId): int
    {
        return UserNotification::query()->where('user_id', $userId)->where('type', 'ticket.critical')->count();
    }
}
