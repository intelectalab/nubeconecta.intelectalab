<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Modules\Orders\Contracts\OnlineGuestGateway;
use App\Modules\WebConnector\Services\OnlineGuestGatewayAdapter;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\MercadoPagoFake;

/**
 * La configuración que el comprador elige en el configurador de la tienda (VPS: SO, ubicación, disco,
 * RAM/CPU y extras) viaja en el `config` de la línea del carrito y DEBE llegar, al pagar, al
 * `order_item.config`, al `service.custom.selection` y al resumen de la tarea de activación asistida
 * (si no, el personal no sabría qué aprovisionar). Antes se perdía: el pipeline solo conservaba el ciclo.
 */
final class VpsConfigFulfillmentTest extends SalesFlowTestCase
{
    use MercadoPagoFake;

    private string $cartToken;

    private object $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeMercadoPago();
        $this->withHeaders(['Origin' => 'https://tienda.test', 'Accept' => 'application/json']);

        $version = $this->getJson("/api/v1/admin/products/{$this->hostingProduct}")->json('data.version');
        $this->patchJson("/api/v1/admin/products/{$this->hostingProduct}", ['version' => $version, 'sellable_online' => true])->assertOk();
        DB::table('product_listings')
            ->where(['organization_id' => $this->org(), 'product_id' => $this->hostingProduct, 'brand_id' => $this->brand])
            ->update(['sellable_online' => true]);

        // Carrito con el plan y la CONFIGURACIÓN elegida en el configurador (como la manda la tienda).
        $this->cartToken = $this->postJson('/api/v1/public/carts', ['brand' => 'marca-a', 'currency' => 'PEN'])->assertCreated()->json('token');
        $this->postJson("/api/v1/public/carts/{$this->cartToken}/items", [
            'product_id' => $this->hostingProduct, 'plan_id' => $this->monthly,
            'config' => [
                'os' => 'Debian 12', 'location' => 'Singapur', 'location_code' => 'sg',
                'disk_type' => 'ssd', 'ram_upgrade' => '8', 'extras' => 'backups', 'assisted' => '1',
            ],
        ])->assertCreated();

        $real = app(OnlineGuestGatewayAdapter::class);
        $this->gateway = new class($real) implements OnlineGuestGateway
        {
            public ?string $code = null;

            public function __construct(private readonly OnlineGuestGateway $inner) {}

            public function findOrCreateCustomer(array $buyer, string $brandId, string $currency): string
            {
                return $this->inner->findOrCreateCustomer($buyer, $brandId, $currency);
            }

            public function sendEmailVerificationCode(string $customerId, string $brandId, string $email, string $code): void
            {
                $this->code = $code;
            }
        };
        $this->app->instance(OnlineGuestGateway::class, $this->gateway);
    }

    public function test_the_buyer_config_reaches_order_service_and_task(): void
    {
        $id = $this->postJson('/api/v1/public/checkout-sessions', [
            'cart_token' => $this->cartToken,
            'name' => 'Comprador VPS', 'email' => 'vps-buyer@example.com',
            'doc_type' => 'dni', 'doc_number' => '87654321',
            'accept_terms' => true, 'accepted_legal_document_version_ids' => [],
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/public/checkout-sessions/{$id}/verify-email", ['cart_token' => $this->cartToken, 'code' => $this->gateway->code])->assertOk();
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/pay", ['cart_token' => $this->cartToken])->assertOk();
        $this->payLast('8001');

        $customerId = DB::table('checkout_sessions')->where('id', $id)->value('customer_id');
        $this->assertNotNull($customerId);

        // 1) La selección llega al order_item.
        $orderItem = DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.customer_id', $customerId)->orderBy('oi.created_at')->first(['oi.config']);
        $this->assertNotNull($orderItem, 'Se creó el pedido con su línea.');
        $itemConfig = json_decode((string) $orderItem->config, true) ?: [];
        $this->assertArrayHasKey('selection', $itemConfig, 'El order_item conserva la selección del comprador.');
        $this->assertSame('Debian 12', $itemConfig['selection']['os']);
        $this->assertSame('ssd', $itemConfig['selection']['disk_type']);

        // 2) La selección llega al servicio.
        $service = DB::table('services')->where('customer_id', $customerId)->orderBy('created_at')->first(['custom', 'status']);
        $this->assertNotNull($service);
        $serviceCustom = json_decode((string) $service->custom, true) ?: [];
        $this->assertArrayHasKey('selection', $serviceCustom, 'El servicio conserva la selección del comprador.');
        $this->assertSame('Debian 12', $serviceCustom['selection']['os']);
        $this->assertSame('Singapur', $serviceCustom['selection']['location']);
        $this->assertSame('8', $serviceCustom['selection']['ram_upgrade']);

        // 3) La tarea de activación resume la selección para el personal.
        $task = DB::table('tasks')->where('customer_id', $customerId)->where('title', 'like', 'Activar servicio%')->first(['description']);
        $this->assertNotNull($task, 'Se creó la tarea de activación asistida.');
        $this->assertStringContainsString('SO Debian 12', (string) $task->description);
        $this->assertStringContainsString('Singapur', (string) $task->description);
        $this->assertStringContainsString('SSD', (string) $task->description);
        $this->assertStringContainsString('+8 GB RAM', (string) $task->description);
        $this->assertStringContainsString('Backups', (string) $task->description);
    }

    private function org(): string
    {
        return (string) DB::table('organizations')->value('id');
    }
}
