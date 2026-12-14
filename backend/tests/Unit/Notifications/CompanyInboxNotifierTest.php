<?php

declare(strict_types=1);

namespace Tests\Unit\Notifications;

use App\Modules\Notifications\Mail\CompanyInboxMail;
use App\Modules\Notifications\Services\CompanyInboxNotifier;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class CompanyInboxNotifierTest extends TestCase
{
    public function test_queues_to_the_configured_inbox_with_reply_to(): void
    {
        Mail::fake();
        config(['hub.support.company_inbox' => 'empresa@nube.test']);

        app(CompanyInboxNotifier::class)->notify('Nuevo ticket TIC-1', ['Cliente: ACME', 'Asunto: Caída'], 'cliente@acme.test');

        Mail::assertQueued(CompanyInboxMail::class, fn (CompanyInboxMail $m): bool => $m->hasTo('empresa@nube.test')
            && $m->replyToAddress === 'cliente@acme.test'
            && $m->subjectLine === 'Nuevo ticket TIC-1'
            && str_contains($m->bodyHtml, 'Cliente: ACME'));
    }

    public function test_sends_nothing_when_no_inbox_configured(): void
    {
        Mail::fake();
        config(['hub.support.company_inbox' => null]);

        app(CompanyInboxNotifier::class)->notify('Nuevo ticket', ['x'], 'cliente@acme.test');

        Mail::assertNothingQueued();
    }

    public function test_body_is_escaped_and_subject_is_truncated(): void
    {
        Mail::fake();
        config(['hub.support.company_inbox' => 'empresa@nube.test']);

        app(CompanyInboxNotifier::class)->notify(str_repeat('A', 300), ['<script>alert(1)</script>']);

        Mail::assertQueued(CompanyInboxMail::class, function (CompanyInboxMail $m): bool {
            return mb_strlen($m->subjectLine) === 200
                && ! str_contains($m->bodyHtml, '<script>')
                && str_contains($m->bodyHtml, '&lt;script&gt;');
        });
    }

    public function test_envelope_drops_an_invalid_reply_to(): void
    {
        $valid = (new CompanyInboxMail('s', '<p>b</p>', 'ok@dominio.test'))->envelope();
        $invalid = (new CompanyInboxMail('s', '<p>b</p>', 'no-es-correo'))->envelope();

        $this->assertCount(1, $valid->replyTo);
        $this->assertSame('ok@dominio.test', $valid->replyTo[0]->address);
        $this->assertCount(0, $invalid->replyTo);
    }
}
