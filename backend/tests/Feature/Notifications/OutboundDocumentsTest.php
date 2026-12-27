<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Modules\Notifications\Mail\NotificationMail;
use App\Modules\Notifications\Services\NotificationService;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Billing\SalesFlowTestCase;

/** Lo que el panel anuncia como "enviado" sale de verdad: respuesta del Libro, cotización y contrato con PDF. */
final class OutboundDocumentsTest extends SalesFlowTestCase
{
    private function complaint(): string
    {
        return $this->postJson('/api/v1/admin/complaints', [
            'brand_id' => $this->brand, 'complaint_type' => 'claim', 'consumer_name' => 'Rosa Prueba', 'consumer_document_type' => 'dni', 'consumer_document_number' => '12345678',
            'consumer_address' => 'Lima', 'consumer_email' => 'rosa@example.test', 'service_description' => 'Hosting', 'detail' => 'Falla', 'consumer_request' => 'Solución', 'response_days' => 15,
        ])->assertCreated()->json('data.id');
    }

    private function answer(string $html = '<p>Le <strong>devolvimos</strong> el dinero.</p>', ?string $file = null): array
    {
        return ['body' => 'Le devolvimos el dinero.', 'body_html' => $html, 'previewed_at' => now()->subMinute()->toISOString()] + ($file !== null ? ['file_id' => $file] : []);
    }

    public function test_complaint_response_is_emailed_with_html_and_evidence(): void
    {
        Storage::fake((string) config('hub.files.disk', 'local'));
        $id = $this->complaint();
        $file = $this->post('/api/v1/admin/files', ['file' => UploadedFile::fake()->image('constancia.png')], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        Mail::fake();
        $this->postJson("/api/v1/admin/complaints/{$id}/responses", $this->answer(file: $file))->assertCreated();

        Mail::assertQueued(NotificationMail::class, function (NotificationMail $mail): bool {
            return $mail->hasTo('rosa@example.test') && str_contains($mail->body, 'Le <strong>devolvimos</strong> el dinero.') && str_contains($mail->body, 'Rosa Prueba')
                && $mail->files[0]['name'] === 'constancia.png' && count($mail->attachments()) === 1;
        });
        $this->assertSame('answered', DB::table('complaints')->where('id', $id)->value('status'));
        $this->assertSame(1, DB::table('notification_deliveries')->where('event', 'complaint.response')->where('entity_id', $id)->count());
    }

    public function test_complaint_is_not_marked_answered_when_the_email_cannot_be_prepared(): void
    {
        $id = $this->complaint();
        Mail::fake();
        // Plantilla desactivada a propósito: no hay con qué escribir.
        $this->postJson('/api/v1/admin/complaints/'.$this->complaint().'/responses', $this->answer())->assertCreated();
        DB::table('notification_templates')->where('code', 'complaint.response')->update(['is_active' => false]);
        $this->assertProblem($this->postJson("/api/v1/admin/complaints/{$id}/responses", $this->answer()), 422, 'validation_failed');
        $this->assertSame('received', DB::table('complaints')->where('id', $id)->value('status'));
        $this->assertSame(0, DB::table('complaint_responses')->where('complaint_id', $id)->count());
    }

    public function test_quote_is_emailed_with_pdf_or_reports_that_there_is_no_address(): void
    {
        Mail::fake();
        $make = fn (): array => $this->postJson('/api/v1/admin/quotes', ['customer_id' => $this->rucCustomer, 'brand_id' => $this->brand, 'currency' => 'PEN', 'items' => [['description' => 'Implementación', 'charge_type' => 'one_time', 'quantity' => 1, 'unit_price_minor' => 100000]]], $this->key())->assertCreated()->json('data');

        DB::table('customers')->where('id', $this->rucCustomer)->update(['email' => null]);
        $quote = $make();
        $this->postJson("/api/v1/admin/quotes/{$quote['id']}/send", ['version' => $quote['version']])->assertOk()->assertJsonPath('data.status', 'sent')->assertJsonPath('meta.email.status', 'no_recipient');
        Mail::assertNothingQueued();

        DB::table('customers')->where('id', $this->rucCustomer)->update(['email' => 'compras@cliente.test']);
        $quote = $make();
        $this->postJson("/api/v1/admin/quotes/{$quote['id']}/send", ['version' => $quote['version']])->assertOk()->assertJsonPath('meta.email', ['status' => 'queued', 'to' => 'compras@cliente.test']);
        Mail::assertQueued(NotificationMail::class, fn (NotificationMail $m): bool => str_contains($m->subjectLine, $quote['number']) && $m->files[0]['mime'] === 'application/pdf' && str_starts_with((string) base64_decode($m->files[0]['content']), '%PDF'));
    }

    public function test_contract_is_emailed_with_its_full_text_in_pdf(): void
    {
        Mail::fake();
        DB::table('customers')->where('id', $this->rucCustomer)->update(['email' => 'legal@cliente.test']);
        $c = $this->postJson('/api/v1/admin/contracts', ['customer_id' => $this->rucCustomer, 'brand_id' => $this->brand, 'currency' => 'PEN', 'body' => "Cláusula primera\nTexto <acordado>"], $this->key())->assertCreated()->json('data');
        $url = "/api/v1/admin/contracts/{$c['id']}";
        $v = $this->postJson("{$url}/submit", ['version' => $c['version']])->assertOk()->json('data.version');
        $v = $this->postJson("{$url}/approve", ['version' => $v])->assertOk()->json('data.version');
        $this->postJson("{$url}/send", ['version' => $v])->assertOk()->assertJsonPath('meta.email.to', 'legal@cliente.test');
        Mail::assertQueued(NotificationMail::class, fn (NotificationMail $m): bool => $m->files[0]['name'] === 'contrato-'.$c['number'].'.pdf' && str_starts_with((string) base64_decode($m->files[0]['content']), '%PDF'));

        $html = view('contracts::contract', ['c' => \App\Modules\Contracts\Models\Contract::query()->with(['currentVersion', 'brand', 'customer'])->find($c['id'])])->render();
        $this->assertStringContainsString('Texto &lt;acordado&gt;', $html);
    }

    /** Un inquilino nuevo no tiene plantillas sembradas: se copian de fábrica al primer uso, sin pisar las propias. */
    public function test_default_templates_are_copied_on_first_use(): void
    {
        Mail::fake();
        DB::table('notification_templates')->where('code', 'service.suspended')->delete();
        $send = fn (string $code) => app(NotificationService::class)->send(['event' => $code, 'template_code' => $code, 'recipient_address' => 'a@b.test', 'dedupe_key' => uniqid(), 'variables' => ['cliente' => '<b>X</b>', 'servicio' => 'Web', 'fecha' => 'hoy']]);
        $this->assertStringContainsString('&lt;b&gt;X&lt;/b&gt;', $send('service.suspended')->body_snapshot);
        $this->assertSame(1, DB::table('notification_templates')->where('code', 'service.suspended')->count());

        DB::table('notification_templates')->where('code', 'service.suspended')->update(['is_active' => false]);
        $this->expectException(ProblemException::class);
        $send('service.suspended');
    }
}
