<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Models\User;
use App\Modules\Notifications\Services\UserNotifier;
use App\Modules\Support\Jobs\CheckPrivacyRequestDeadlines;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Solicitudes ARCO del titular de datos (Ley 29733): registro con acuse y ticket,
 * verificación de identidad obligatoria antes de responder/rechazar, y job de plazo
 * que alerta a los responsables una sola vez por etapa.
 */
final class PrivacyRequestTest extends IdentityTestCase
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
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad ARCO SAC', 'tax_id' => '20000000085'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'arco', 'name' => 'ARCO', 'portal_domain' => 'arco.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }

    /** @return array<string,mixed> */
    private function validRequest(array $overrides = []): array
    {
        return array_merge([
            'brand_id' => $this->brand, 'request_type' => 'access',
            'requester_name' => 'Ana Titular', 'requester_email' => 'ana@titular.test',
            'requester_document_type' => 'dni', 'requester_document_number' => '45678901',
            'detail' => 'Quiero una copia de mis datos personales.',
        ], $overrides);
    }

    public function test_register_opens_ticket_sets_plazo_and_sends_ack(): void
    {
        $data = $this->postJson('/api/v1/admin/privacy-requests', $this->validRequest())->assertCreated()->json('data');

        $this->assertStringStartsWith('PRV-', $data['code']);
        $this->assertSame('received', $data['status']);
        $this->assertNotNull($data['due_at']);

        $ticket = DB::table('tickets')->where('id', $data['ticket_id'])->first();
        $this->assertSame('request', $ticket->type);
        $this->assertNotNull($ticket->resolution_due_at);

        // Acuse de recibo al titular.
        $ack = DB::table('notification_deliveries')->where('event', 'privacy_request.received')->where('entity_id', $data['id'])->first();
        $this->assertNotNull($ack);
        $this->assertSame('ana@titular.test', $ack->recipient_address);
    }

    public function test_cannot_answer_or_reject_without_verified_identity(): void
    {
        $r = $this->postJson('/api/v1/admin/privacy-requests', $this->validRequest())->assertCreated()->json('data');

        // Sin verificar identidad: responder y rechazar fallan.
        $this->assertProblem($this->postJson("/api/v1/admin/privacy-requests/{$r['id']}/answer", ['version' => $r['version'], 'response_summary' => 'Adjunto copia.']), 422, 'validation_failed');
        $this->assertProblem($this->postJson("/api/v1/admin/privacy-requests/{$r['id']}/reject", ['version' => $r['version'], 'response_summary' => 'Fuera de alcance.']), 422, 'validation_failed');

        // Verificar identidad → in_progress.
        $v = $this->postJson("/api/v1/admin/privacy-requests/{$r['id']}/verify-identity", ['version' => $r['version']])->assertOk()->json('data');
        $this->assertSame('in_progress', $v['status']);
        $this->assertNotNull($v['identity_verified_at']);

        // Ahora sí responde.
        $a = $this->postJson("/api/v1/admin/privacy-requests/{$r['id']}/answer", ['version' => $v['version'], 'response_summary' => 'Adjunto copia de sus datos.'])->assertOk()->json('data');
        $this->assertSame('answered', $a['status']);
        $this->assertNotNull($a['answered_at']);
        $this->assertSame('Adjunto copia de sus datos.', $a['response_summary']);

        // Una solicitud cerrada no se vuelve a responder.
        $this->assertProblem($this->postJson("/api/v1/admin/privacy-requests/{$r['id']}/answer", ['version' => $a['version'], 'response_summary' => 'Otra vez.']), 422, 'validation_failed');
    }

    public function test_reject_requires_identity_and_records_reason(): void
    {
        $r = $this->postJson('/api/v1/admin/privacy-requests', $this->validRequest(['request_type' => 'opposition']))->assertCreated()->json('data');
        $v = $this->postJson("/api/v1/admin/privacy-requests/{$r['id']}/verify-identity", ['version' => $r['version']])->assertOk()->json('data');
        $a = $this->postJson("/api/v1/admin/privacy-requests/{$r['id']}/reject", ['version' => $v['version'], 'response_summary' => 'La solicitud excede el alcance de la ley.'])->assertOk()->json('data');

        $this->assertSame('rejected', $a['status']);
        $this->assertNotNull($a['answered_at']);
        $this->assertSame('La solicitud excede el alcance de la ley.', $a['response_summary']);
    }

    public function test_deadline_job_alerts_overdue_once(): void
    {
        $r = $this->postJson('/api/v1/admin/privacy-requests', $this->validRequest())->assertCreated()->json('data');
        // Vencida ayer (received_at se mantiene antes del due_at por el CHECK del esquema).
        DB::table('privacy_requests')->where('id', $r['id'])->update(['received_at' => now()->subDays(16), 'due_at' => now()->subDay()]);

        app(CurrentOrganization::class)->set($this->org); // el job corre fuera de una petición HTTP
        $job = new CheckPrivacyRequestDeadlines;
        $counts = $job->handle(app(UserNotifier::class), app(AuditLogger::class));
        $this->assertSame(1, $counts['overdue']);
        $this->assertSame(1, $counts['alerts']);

        // El admin (tiene complaints.* ⟶ privacy_request.update) recibió la alerta en el panel.
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $this->admin->id)->where('type', 'privacy.overdue')->count());

        // Segunda corrida: no duplica la alerta (dedupe por auditoría).
        $again = $job->handle(app(UserNotifier::class), app(AuditLogger::class));
        $this->assertSame(0, $again['alerts']);
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $this->admin->id)->where('type', 'privacy.overdue')->count());
    }
}
