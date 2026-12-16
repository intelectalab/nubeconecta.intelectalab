<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Models\User;
use App\Modules\Notifications\Services\UserNotifier;
use App\Modules\Settings\Services\SettingsResolver;
use App\Modules\Support\Jobs\CheckComplaintDeadlines;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Plazo legal de respuesta del Libro de Reclamaciones (INDECOPI): el job vigila
 * las hojas abiertas y alerta a quienes pueden responderlas antes del vencimiento
 * (según complaints.alert_days_before) y cuando vencen, una sola vez por etapa.
 * Solo avisa: no cierra ni anonimiza nada.
 */
final class ComplaintDeadlineTest extends IdentityTestCase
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
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin);
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad LRC SAC', 'tax_id' => '20000000085'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'lrc', 'name' => 'LRC', 'portal_domain' => 'lrc.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
    }

    private function newComplaint(): array
    {
        return $this->postJson('/api/v1/admin/complaints', [
            'brand_id' => $this->brand, 'complaint_type' => 'claim',
            'consumer_name' => 'Juan Consumidor', 'consumer_document_type' => 'dni', 'consumer_document_number' => '45678901',
            'consumer_address' => 'Av. Siempre Viva 123', 'consumer_email' => 'juan@consumidor.test',
            'service_description' => 'Plan de hosting anual', 'detail' => 'No se activó mi servicio.',
            'consumer_request' => 'Solicito la activación o el reembolso.', 'response_days' => 15,
        ])->assertCreated()->json('data');
    }

    private function runJob(): array
    {
        app(CurrentOrganization::class)->set($this->org); // el job corre fuera de una petición HTTP
        return (new CheckComplaintDeadlines)->handle(app(UserNotifier::class), app(AuditLogger::class), app(SettingsResolver::class));
    }

    public function test_alerts_overdue_once(): void
    {
        $c = $this->newComplaint();
        // Vencida ayer (received_at antes del due_at por el CHECK del esquema).
        DB::table('complaints')->where('id', $c['id'])->update(['received_at' => now()->subDays(20), 'due_at' => now()->subDay()]);

        $counts = $this->runJob();
        $this->assertSame(1, $counts['overdue']);
        $this->assertSame(1, $counts['alerts']);
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $this->admin->id)->where('type', 'complaint.overdue')->count());

        // Segunda corrida: no duplica (dedupe por auditoría).
        $again = $this->runJob();
        $this->assertSame(0, $again['alerts']);
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $this->admin->id)->where('type', 'complaint.overdue')->count());
    }

    public function test_warns_before_due_within_configured_threshold(): void
    {
        $c = $this->newComplaint();
        // Vence en 3 días: dentro del umbral de aviso (complaints.alert_days_before incluye 5), aún no el de 1.
        DB::table('complaints')->where('id', $c['id'])->update(['due_at' => now()->addDays(3)]);

        $counts = $this->runJob();
        $this->assertSame(1, $counts['due_soon']);
        $this->assertSame(0, $counts['overdue']);
        $this->assertSame(1, $counts['alerts']);
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $this->admin->id)->where('type', 'complaint.due_soon')->count());

        // No duplica la misma etapa.
        $this->assertSame(0, $this->runJob()['alerts']);
    }

    public function test_within_plazo_and_closed_are_ignored(): void
    {
        // Dentro de plazo holgado (vence en 30 días, lejos de cualquier umbral).
        $ok = $this->newComplaint();
        DB::table('complaints')->where('id', $ok['id'])->update(['due_at' => now()->addDays(30)]);

        // Vencida pero ya respondida: fuera del alcance del job.
        $answered = $this->newComplaint();
        DB::table('complaints')->where('id', $answered['id'])->update(['received_at' => now()->subDays(20), 'due_at' => now()->subDay(), 'status' => 'answered', 'answered_at' => now()]);

        $counts = $this->runJob();
        $this->assertSame(0, $counts['alerts']);
        $this->assertSame(0, $counts['overdue']);
        $this->assertSame(0, $counts['due_soon']);
    }
}
