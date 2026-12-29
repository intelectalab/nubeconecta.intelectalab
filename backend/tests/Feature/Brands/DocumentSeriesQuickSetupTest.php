<?php

declare(strict_types=1);

namespace Tests\Feature\Brands;

use App\Models\User;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/** Historia 555: series de boleta (B001) y factura (F001) en un solo paso. */
final class DocumentSeriesQuickSetupTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const URL = '/api/v1/admin/document-series/suggest';

    private User $admin;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
        $this->org = (string) app(CurrentOrganization::class)->id();
    }

    private function legalEntity(): string
    {
        $id = DB::table('legal_entities')->where('organization_id', $this->org)->orderBy('created_at')->value('id');

        return $id !== null ? (string) $id
            : (string) $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');
    }

    public function test_creates_receipt_and_invoice_series_in_one_step(): void
    {
        $entity = $this->legalEntity();
        DB::table('document_series')->where('legal_entity_id', $entity)->delete();

        $res = $this->postJson(self::URL, [])->assertStatus(201);
        $res->assertJsonPath('data.created', 2);
        $series = collect($res->json('data.series'))->pluck('series')->all();
        $this->assertContains('B001', $series);
        $this->assertContains('F001', $series);

        $this->assertTrue(DB::table('document_series')->where('legal_entity_id', $entity)->where('document_type', 'receipt')->where('is_active', true)->exists());
        $this->assertTrue(DB::table('document_series')->where('legal_entity_id', $entity)->where('document_type', 'invoice')->where('is_active', true)->exists());
        $this->assertTrue(DB::table('audit_events')->where('organization_id', $this->org)->where('action', 'document_series.created')->exists());
    }

    public function test_is_idempotent_and_does_not_duplicate(): void
    {
        $entity = $this->legalEntity();
        DB::table('document_series')->where('legal_entity_id', $entity)->delete();

        $this->postJson(self::URL, [])->assertStatus(201)->assertJsonPath('data.created', 2);
        $this->postJson(self::URL, [])->assertStatus(200)->assertJsonPath('data.created', 0);

        $this->assertSame(1, DB::table('document_series')->where('legal_entity_id', $entity)->where('document_type', 'receipt')->where('is_active', true)->count());
        $this->assertSame(1, DB::table('document_series')->where('legal_entity_id', $entity)->where('document_type', 'invoice')->where('is_active', true)->count());
    }

    public function test_requires_create_permission(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->makeUser([]));
        $this->postJson(self::URL, [])->assertStatus(403);
    }
}
