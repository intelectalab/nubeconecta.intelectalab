<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Modules\Services\Events\ServiceActivated;
use App\Modules\Services\Listeners\SendServiceStatusNotice;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Services\ServiceLifecycle;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Billing\SalesFlowTestCase;

/**
 * Avisos por correo al cliente sobre el estado de su servicio: activado, suspendido,
 * reactivado y cancelado. Los eventos de ciclo de vida corren en vivo en estos tests.
 */
final class ServiceStatusNotificationsTest extends SalesFlowTestCase
{
    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = (string) DB::table('organizations')->value('id');
    }

    private function pendingService(string $email): Service
    {
        $customer = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'Cliente Servicio SAC', 'tax_id_type' => 'ruc',
            'tax_id' => self::ruc(random_int(100, 9999)), 'email' => $email, 'country' => 'PE',
            'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data.id');
        $this->approvedOrder($customer, [['plan_id' => $this->monthly, 'quantity' => 1]]);

        return Service::query()->where('customer_id', $customer)->firstOrFail();
    }

    private function deliveredTo(string $event, string $serviceId): ?object
    {
        return DB::table('notification_deliveries')->where('event', $event)->where('entity_id', $serviceId)->first();
    }

    public function test_lifecycle_transitions_notify_customer(): void
    {
        $lc = app(ServiceLifecycle::class);
        $service = $this->pendingService('servicio@cliente.test');

        $service = $lc->transition($service, 'activate', null, null);
        $service = $lc->transition($service, 'suspend', 'falta de pago', null);
        $service = $lc->transition($service, 'reactivate', 'regularizado', null);
        $lc->transition($service, 'cancel', 'a pedido del cliente', null);

        foreach (['service.activated', 'service.suspended', 'service.reactivated', 'service.cancelled'] as $event) {
            $d = $this->deliveredTo($event, $service->id);
            $this->assertNotNull($d, "falta el aviso {$event}");
            $this->assertSame('servicio@cliente.test', $d->recipient_address);
        }
    }

    public function test_vps_activation_is_skipped(): void
    {
        // La activación de un VPS ya se comunica con service.access_ready; no duplicar.
        $service = $this->pendingService('vps@cliente.test');
        $service->forceFill(['custom' => ['vps_instance_id' => 'demo-inst']])->save();

        app(SendServiceStatusNotice::class)->handle(new ServiceActivated($this->org, $service->id, (string) $service->customer_id));

        $this->assertNull($this->deliveredTo('service.activated', $service->id));
    }
}
