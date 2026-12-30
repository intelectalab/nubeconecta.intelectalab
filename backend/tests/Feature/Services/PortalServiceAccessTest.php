<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Modules\Identity\Mail\MfaCodeMail;
use App\Modules\Inventory\Contracts\VpsGateway;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Support\VpsProvisioner;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\FakeOrgGateways;

/** Gateway mínimo para aprovisionar un VPS en las pruebas del portal. */
final class RevealStubVpsGateway implements VpsGateway
{
    public function isConfigured(): bool { return true; }

    public function createInstance(array $params): array { return ['ok' => true, 'external_id' => '601']; }

    public function getInstance(string $instanceId): array { return ['ok' => true, 'status' => 'running', 'ipv4' => '9.9.9.9']; }

    public function listImages(): array { return ['ok' => true, 'images' => []]; }

    public function createSecret(string $name, string $type, string $value): array { return ['ok' => true, 'secret_id' => 88]; }
}

/**
 * Portal: el cliente obtiene la contraseña de su VPS. Solo el dueño del servicio;
 * un servicio ajeno responde 404 (sin IDOR). La contraseña nunca viaja fuera de aquí.
 */
final class PortalServiceAccessTest extends SalesFlowTestCase
{
    /** Aprovisiona un VPS para el cliente indicado y devuelve el servicio con credencial en la Bóveda. */
    private function provisionedVpsService(string $customerId): Service
    {
        $org = (string) DB::table('products')->where('id', $this->hostingProduct)->value('organization_id');
        $provider = (string) Str::uuid();
        DB::table('providers')->insert(['id' => $provider, 'organization_id' => $org, 'code' => 'contabo-p-'.Str::random(4), 'name' => 'Contabo', 'type' => 'hosting']);
        $this->putJson("/api/v1/admin/products/{$this->hostingProduct}/vps-spec", [
            'vcpu' => 2, 'ram_mb' => 4096, 'disk_gb' => 100, 'provider_id' => $provider, 'provider_plan_ref' => 'V91',
        ])->assertSuccessful();

        $this->approvedOrder($customerId, [['plan_id' => $this->monthly, 'quantity' => 1]]);
        $service = Service::query()->where('product_id', $this->hostingProduct)->where('customer_id', $customerId)->firstOrFail();
        $service->forceFill(['custom' => array_merge((array) $service->custom, ['os' => 'img-ubuntu'])])->save();
        app(CurrentOrganization::class)->set((string) $service->organization_id);

        Bus::fake();
        (new VpsProvisioner(new FakeOrgGateways(vps: new RevealStubVpsGateway), app(VaultService::class)))->provision($service);
        $service->refresh();
        // Simula que el sondeo ya fijó la IP (el reveal la devuelve desde custom).
        $service->forceFill(['custom' => array_merge((array) $service->custom, ['vps_ip' => '9.9.9.9', 'vps_status' => 'ready'])])->save();

        return $service->refresh();
    }

    public function test_owner_reveals_vps_password_and_leaves_audit_trail(): void
    {
        Mail::fake();
        $service = $this->provisionedVpsService($this->rucCustomer);
        $owner = $this->portalUser($this->rucCustomer, 'owner.vps@ex.test');
        $secretId = (string) $service->custom['vps_vault_secret_id'];

        $this->actAs($owner);

        // Paso 1: sin código, se envía un código de verificación al correo y aún no revela.
        $this->postJson("/api/v1/portal/services/{$service->id}/access/reveal")
            ->assertOk()
            ->assertJsonPath('data.code_required', true)
            ->assertJsonMissingPath('data.password');

        $code = null;
        Mail::assertQueued(MfaCodeMail::class, function (MfaCodeMail $mail) use (&$code, $owner): bool {
            $code = $mail->code;

            return $mail->hasTo($owner->email);
        });
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $code);

        // Un código equivocado no revela.
        $this->assertProblem($this->postJson("/api/v1/portal/services/{$service->id}/access/reveal", ['code' => '000000']), 422, 'invalid_mfa_code');

        // Paso 2: con el código correcto, revela la contraseña.
        $res = $this->postJson("/api/v1/portal/services/{$service->id}/access/reveal", ['code' => $code])->assertOk();

        $res->assertJsonPath('data.username', 'root');
        $res->assertJsonPath('data.ip', '9.9.9.9');
        $password = (string) $res->json('data.password');
        $this->assertNotSame('', $password);
        $this->assertGreaterThanOrEqual(20, strlen($password));
        // Sin caché: la contraseña no debe quedar almacenada por el navegador/proxy.
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));

        // Bitácora: queda registrada la revelación del cliente sobre ESTE secreto.
        $this->assertDatabaseHas('secret_access_logs', [
            'secret_id' => $secretId, 'user_id' => $owner->id, 'action' => 'reveal',
        ]);
    }

    public function test_non_owner_cannot_reveal_another_customers_service(): void
    {
        $service = $this->provisionedVpsService($this->rucCustomer);
        $this->portalUser($this->rucCustomer, 'owner2.vps@ex.test');
        $intruder = $this->portalUser($this->dniCustomer, 'intruder.vps@ex.test');

        $this->actAs($intruder);
        // El servicio es de otro cliente → 404 (no filtra su existencia).
        $this->assertProblem($this->postJson("/api/v1/portal/services/{$service->id}/access/reveal"), 404, 'not_found');
    }

    public function test_service_without_credential_returns_404(): void
    {
        // Servicio normal (sin VPS): no tiene vps_vault_secret_id.
        $this->approvedOrder($this->rucCustomer, [['plan_id' => $this->monthly, 'quantity' => 1]]);
        $service = Service::query()->where('customer_id', $this->rucCustomer)->firstOrFail();
        $owner = $this->portalUser($this->rucCustomer, 'owner3.vps@ex.test');

        $this->actAs($owner);
        $this->assertProblem($this->postJson("/api/v1/portal/services/{$service->id}/access/reveal"), 404, 'no_credential');
    }
}
