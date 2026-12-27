<?php

declare(strict_types=1);

namespace Tests\Unit\Notifications;

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Identity\Models\Organization;
use App\Modules\Notifications\Mail\CompanyInboxMail;
use App\Modules\Notifications\Services\CompanyInboxNotifier;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class CompanyInboxNotifierTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = IdentitySeeder::class;

    /** Fija la organización operadora, única que usa el buzón global (D-46). */
    private function opOrg(): void
    {
        app(CurrentOrganization::class)->set((string) Organization::query()->operators()->orderBy('created_at')->value('id'));
    }

    public function test_queues_to_the_configured_inbox_with_reply_to(): void
    {
        Mail::fake();
        $this->opOrg();
        config(['hub.support.company_inbox' => 'empresa@nube.test']);

        app(CompanyInboxNotifier::class)->notify('Nuevo ticket TIC-1', ['Cliente: ACME', 'Asunto: Caída'], 'cliente@acme.test');

        Mail::assertQueued(CompanyInboxMail::class, fn (CompanyInboxMail $m): bool => $m->hasTo('empresa@nube.test')
            && $m->replyToAddress === 'cliente@acme.test'
            && $m->subjectLine === 'Nuevo ticket TIC-1'
            && str_contains($m->body, 'Cliente: ACME')
            && ! str_contains($m->body, '<'));
    }

    public function test_sends_nothing_when_no_inbox_configured(): void
    {
        Mail::fake();
        config(['hub.support.company_inbox' => null]);

        app(CompanyInboxNotifier::class)->notify('Nuevo ticket', ['x'], 'cliente@acme.test');

        Mail::assertNothingQueued();
    }

    public function test_body_is_plain_text_and_subject_is_truncated(): void
    {
        Mail::fake();
        $this->opOrg();
        config(['hub.support.company_inbox' => 'empresa@nube.test']);

        app(CompanyInboxNotifier::class)->notify(str_repeat('A', 300), ['Mensaje: hola mundo']);

        Mail::assertQueued(CompanyInboxMail::class, function (CompanyInboxMail $m): bool {
            return mb_strlen($m->subjectLine) === 200
                && str_contains($m->body, 'Mensaje: hola mundo')
                && ! str_contains($m->body, '<');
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
