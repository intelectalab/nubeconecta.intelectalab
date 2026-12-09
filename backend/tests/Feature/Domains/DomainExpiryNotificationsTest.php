<?php

declare(strict_types=1);

namespace Tests\Feature\Domains;

use App\Modules\Domains\Jobs\SendDomainExpiryNotices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;

/** Aviso al cliente de dominios próximos a vencer (30/15/7/0 días) vía SendDomainExpiryNotices. */
final class DomainExpiryNotificationsTest extends SalesFlowTestCase
{
    private string $org;

    private string $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = (string) DB::table('organizations')->value('id');
        $this->customer = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'Cliente Dominio SAC', 'tax_id_type' => 'ruc',
            'tax_id' => self::ruc(321), 'email' => 'dominios@cliente.test', 'country' => 'PE',
            'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data.id');
    }

    private function domain(string $name, string $expires): string
    {
        $id = (string) Str::uuid();
        DB::table('domains')->insert([
            'id' => $id, 'organization_id' => $this->org, 'name' => $name, 'tld' => 'pe',
            'holder' => 'customer', 'customer_id' => $this->customer, 'status' => 'active',
            'registry_expires_at' => $expires,
        ]);

        return $id;
    }

    public function test_notifies_domains_at_milestones_only(): void
    {
        $in30 = $this->domain('vence30.pe', now()->addDays(30)->toDateString());
        $in7 = $this->domain('vence7.pe', now()->addDays(7)->toDateString());
        $today = $this->domain('vencehoy.pe', now()->toDateString());
        $in20 = $this->domain('vence20.pe', now()->addDays(20)->toDateString()); // NO es hito

        $sent = app(SendDomainExpiryNotices::class)->handle(app(\App\Modules\Notifications\Services\NotificationService::class));
        $this->assertSame(3, $sent);

        foreach ([$in30, $in7, $today] as $id) {
            $d = DB::table('notification_deliveries')->where('event', 'domain.expiry_notice')->where('entity_id', $id)->first();
            $this->assertNotNull($d, "falta aviso para {$id}");
            $this->assertSame('dominios@cliente.test', $d->recipient_address);
        }
        // El de +20 días no recibe aviso (no cae en un hito).
        $this->assertSame(0, DB::table('notification_deliveries')->where('event', 'domain.expiry_notice')->where('entity_id', $in20)->count());

        // "hoy" vs "en N dias" en el cuerpo.
        $bodyToday = (string) DB::table('notification_deliveries')->where('entity_id', $today)->value('body_snapshot');
        $this->assertStringContainsString('hoy', $bodyToday);

        // Idempotente: re-correr el mismo día no duplica.
        app(SendDomainExpiryNotices::class)->handle(app(\App\Modules\Notifications\Services\NotificationService::class));
        $this->assertSame(1, DB::table('notification_deliveries')->where('event', 'domain.expiry_notice')->where('entity_id', $in30)->count());
    }

    public function test_skips_domains_without_customer_or_inactive(): void
    {
        // Dominio de la empresa (holder=company, sin cliente) no genera aviso.
        $companyId = (string) Str::uuid();
        DB::table('domains')->insert([
            'id' => $companyId, 'organization_id' => $this->org, 'name' => 'empresa.pe', 'tld' => 'pe',
            'holder' => 'company', 'customer_id' => null, 'status' => 'active',
            'registry_expires_at' => now()->addDays(7)->toDateString(),
        ]);

        $sent = app(SendDomainExpiryNotices::class)->handle(app(\App\Modules\Notifications\Services\NotificationService::class));
        $this->assertSame(0, $sent);
    }
}
