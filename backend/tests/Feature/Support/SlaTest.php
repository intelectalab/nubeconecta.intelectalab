<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Models\User;
use App\Modules\Settings\Models\BusinessHour;
use App\Modules\Support\Models\SlaPolicy;
use App\Modules\Support\Models\SlaTarget;
use App\Shared\Organization\CurrentOrganization;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * SLA del help desk (M-HLP): al crear un ticket se fijan vencimientos en tiempo
 * hábil; el job marca el incumplimiento y alerta al warn % y al 100 %; las
 * pausas detienen el reloj. Horario Lun-Vie 09:00-18:00 America/Lima.
 */
final class SlaTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $admin;
    private string $brand;
    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->org = $this->admin->organization_id;
        $this->actAs($this->admin);
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad SLA SAC', 'tax_id' => '20000000092'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'slatest', 'name' => 'SLA Test', 'portal_domain' => 'sla.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');

        $this->orgScope();
        foreach (range(1, 5) as $weekday) {
            BusinessHour::query()->create(['calendar' => 'default', 'timezone' => 'America/Lima', 'weekday' => $weekday, 'opens_at' => '09:00', 'closes_at' => '18:00']);
        }
        $policy = SlaPolicy::query()->create(['name' => 'General', 'scope_type' => 'global', 'warn_at_percent' => 75, 'alert_recipients' => [$this->admin->id]]);
        SlaTarget::query()->create(['sla_policy_id' => $policy->id, 'priority' => 'medium', 'first_response_minutes' => 60, 'resolution_minutes' => 120]);
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }

    /** Fija la organización operadora para lecturas/escrituras fuera de una petición HTTP. */
    private function orgScope(): void
    {
        app(CurrentOrganization::class)->set($this->org);
    }

    private function ticketRow(string $id): object
    {
        return DB::table('tickets')->where('id', $id)->first();
    }

    public function test_due_dates_breach_alerts_and_pause(): void
    {
        // Lunes 10:00 Lima (15:00 UTC): dentro del horario de atención.
        Carbon::setTestNow('2026-11-02 15:00:00');
        try {
            $id = $this->postJson('/api/v1/admin/tickets', ['brand_id' => $this->brand, 'channel' => 'portal', 'subject' => 'Caja de SLA'])->assertCreated()->json('data.id');
            $row = $this->ticketRow($id);
            // +60 min hábiles → 16:00 UTC; +120 min → 17:00 UTC.
            $this->assertNotNull($row->sla_policy_id);
            $this->assertTrue(CarbonImmutable::parse($row->first_response_due_at)->equalTo(CarbonImmutable::parse('2026-11-02 16:00:00', 'UTC')));
            $this->assertTrue(CarbonImmutable::parse($row->resolution_due_at)->equalTo(CarbonImmutable::parse('2026-11-02 17:00:00', 'UTC')));

            // Dentro de plazo: el job no marca nada ni alerta.
            $this->orgScope();
            $this->artisan('hub:support:check-sla')->assertSuccessful();
            $this->assertFalse((bool) $this->ticketRow($id)->sla_breached);
            $this->assertSame(0, DB::table('user_notifications')->where('user_id', $this->admin->id)->whereIn('type', ['sla.warn', 'sla.breach'])->count());

            // 16:05 UTC: pasó la primera respuesta (vence 16:00) y su aviso previo (15:45); la solución aún no.
            Carbon::setTestNow('2026-11-02 16:05:00');
            $this->orgScope();
            $this->artisan('hub:support:check-sla')->assertSuccessful();
            $row = $this->ticketRow($id);
            $alerts = json_decode((string) $row->custom, true)['sla_alerts'] ?? [];
            $this->assertEqualsCanonicalizing(['first_response_warn', 'first_response_breach'], $alerts);
            $this->assertFalse((bool) $row->sla_breached); // solo el incumplimiento de solución marca sla_breached
            $this->assertSame(1, DB::table('user_notifications')->where('user_id', $this->admin->id)->where('type', 'sla.breach')->count());

            // 17:05 UTC: pasó la solución (vence 17:00) → sla_breached y alertas de solución.
            Carbon::setTestNow('2026-11-02 17:05:00');
            $this->orgScope();
            $this->artisan('hub:support:check-sla')->assertSuccessful();
            $row = $this->ticketRow($id);
            $alerts = json_decode((string) $row->custom, true)['sla_alerts'] ?? [];
            $this->assertEqualsCanonicalizing(['first_response_warn', 'first_response_breach', 'resolution_warn', 'resolution_breach'], $alerts);
            $this->assertTrue((bool) $row->sla_breached);

            // Idempotente: repetir no agrega alertas nuevas.
            $before = DB::table('user_notifications')->where('user_id', $this->admin->id)->count();
            $this->orgScope();
            $this->artisan('hub:support:check-sla')->assertSuccessful();
            $this->assertSame($before, DB::table('user_notifications')->where('user_id', $this->admin->id)->count());

            // Un ticket nuevo recién creado a las 17:05 (12:05 Lima) queda dentro de plazo.
            $fresh = $this->postJson('/api/v1/admin/tickets', ['brand_id' => $this->brand, 'channel' => 'portal', 'subject' => 'Fresco'])->assertCreated()->json('data.id');
            $this->orgScope();
            $this->artisan('hub:support:check-sla')->assertSuccessful();
            $this->assertFalse((bool) $this->ticketRow($fresh)->sla_breached);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_pause_stops_the_clock_on_waiting_customer(): void
    {
        Carbon::setTestNow('2026-11-02 15:00:00');
        try {
            $created = $this->postJson('/api/v1/admin/tickets', ['brand_id' => $this->brand, 'channel' => 'portal', 'subject' => 'Pausa'])->assertCreated()->json('data');
            $id = $created['id'];
            $v = (int) $this->ticketRow($id)->version;
            $this->patchJson("/api/v1/admin/tickets/{$id}", ['version' => $v, 'status' => 'in_progress'])->assertOk();
            $v = (int) $this->ticketRow($id)->version;
            $this->patchJson("/api/v1/admin/tickets/{$id}", ['version' => $v, 'status' => 'waiting_customer'])->assertOk();
            $this->assertNotNull($this->ticketRow($id)->sla_paused_since);

            // Reanuda 30 min después: acumula la pausa y corre el vencimiento efectivo.
            Carbon::setTestNow('2026-11-02 15:30:00');
            $v = (int) $this->ticketRow($id)->version;
            $this->patchJson("/api/v1/admin/tickets/{$id}", ['version' => $v, 'status' => 'in_progress'])->assertOk();
            $row = $this->ticketRow($id);
            $this->assertNull($row->sla_paused_since);
            $this->assertSame(30, (int) $row->sla_paused_minutes);
        } finally {
            Carbon::setTestNow();
        }
    }
}
