<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Models\User;
use App\Modules\Providers\Models\Provider;
use App\Modules\Providers\Models\ProviderAccount;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * El asistente «Activa tu tienda» pide solo los pasos del modo en que opera la empresa
 * (ajuste onboarding.sales_mode). En «panel» basta identidad, IGV, series y facturación
 * electrónica para quedar listo; en «online» hacen falta además pasarela, productos,
 * términos e interruptor. El modo cambia qué se le PIDE al inquilino, nunca lo que el
 * backend permite: publicar la tienda web sigue exigiendo el set online completo.
 */
final class ReadinessModeTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const READINESS = '/api/v1/admin/web-connector/online-sales/readiness';

    private const STORE = '/api/v1/admin/web-connector/online-sales/store';

    private User $admin;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->forgetScopedInstances();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
        $this->org = (string) app(CurrentOrganization::class)->id();
    }

    /** @return array<string, mixed> */
    private function readiness(): array
    {
        $this->app->forgetScopedInstances();

        return $this->getJson(self::READINESS)->assertOk()->json('data');
    }

    private function setMode(string $mode): void
    {
        DB::table('settings')->updateOrInsert(
            ['organization_id' => $this->org, 'key' => 'onboarding.sales_mode', 'scope_type' => 'global', 'scope_id' => null],
            ['value' => json_encode($mode), 'updated_at' => now()],
        );
        $this->app->forgetScopedInstances();
    }

    private function connectEInvoice(): void
    {
        $provider = Provider::query()->firstOrCreate(
            ['code' => 'einvoice'],
            ['name' => 'Facturación electrónica', 'type' => 'einvoice', 'connector' => 'nubefact', 'cost_currency' => 'PEN'],
        );
        ProviderAccount::create([
            'provider_id' => $provider->id, 'label' => 'Facturación electrónica', 'connector' => 'nubefact', 'connector_enabled' => true,
        ]);
    }

    /** Deja listos los 4 pasos del modo panel (sin pasarela, productos ni términos). */
    private function makePanelReady(): void
    {
        $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Tienda SAC', 'tax_id' => '20000000001'])->assertCreated();
        DB::table('tax_rates')->updateOrInsert(
            ['organization_id' => $this->org, 'code' => 'igv'],
            ['id' => (string) Str::uuid(), 'name' => 'IGV', 'country' => 'PE', 'rate_percent' => 18, 'effective_from' => now()->subYear()->toDateString(), 'effective_to' => null, 'updated_at' => now(), 'created_at' => now()],
        );
        $this->postJson('/api/v1/admin/document-series/suggest', [])->assertStatus(201);
        $this->connectEInvoice();
    }

    public function test_panel_mode_asks_only_panel_steps(): void
    {
        $data = $this->readiness();
        $this->assertSame('panel', $data['mode']);
        $this->assertSame(['legal_entity', 'tax_rate', 'series', 'einvoice'], array_column($data['items'], 'key'));
    }

    public function test_online_mode_asks_the_full_web_set(): void
    {
        $this->setMode('online');
        $data = $this->readiness();
        $this->assertSame('online', $data['mode']);
        $this->assertSame(['legal_entity', 'tax_rate', 'series', 'einvoice', 'gateway', 'products', 'terms', 'switch'], array_column($data['items'], 'key'));
    }

    public function test_panel_mode_is_ready_without_the_web_steps(): void
    {
        $this->makePanelReady();
        $data = $this->readiness();
        $this->assertTrue($data['ready'], 'El modo panel debería quedar listo con identidad, IGV, series y e-facturación: '.json_encode($data['items']));
    }

    public function test_einvoice_step_reflects_a_connected_provider(): void
    {
        ProviderAccount::query()->whereIn('connector', ['nubefact', 'own_einvoice'])->delete();
        $before = collect($this->readiness()['items'])->firstWhere('key', 'einvoice');
        $this->assertFalse($before['done']);

        $this->connectEInvoice();
        $after = collect($this->readiness()['items'])->firstWhere('key', 'einvoice');
        $this->assertTrue($after['done']);
    }

    public function test_panel_mode_never_lets_the_web_store_publish_without_its_steps(): void
    {
        $this->makePanelReady();

        // El asistente del panel dice «listo»…
        $this->assertTrue($this->readiness()['ready']);

        // …pero publicar la tienda web sigue bloqueado: su guarda usa el set online completo.
        $this->app->forgetScopedInstances();
        $this->getJson(self::STORE)->assertOk()->assertJsonPath('data.can_publish', false);
        $this->postJson(self::STORE.'/publish', [])->assertStatus(422);
    }
}
