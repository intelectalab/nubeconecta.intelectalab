<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Modules\Notifications\Services\TenantMailer;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Correo por inquilino (D-46): un aviso de un inquilino sale por el SMTP de SU
 * cuenta elastic_email (Bóveda del inquilino); la operadora y un inquilino sin
 * cuenta propia usan el mailer por defecto.
 */
final class TenantMailerTest extends IdentityTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
    }

    /** Crea una cuenta de proveedor de correo con el conector elastic_email y sus credenciales en la Bóveda. */
    private function elasticAccount(array $credentials): void
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'EE', 'name' => 'Elastic Email', 'type' => 'email'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Correo'])->assertCreated()->json('data');
        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'], 'connector' => 'elastic_email', 'connector_enabled' => true,
            'credentials' => $credentials,
        ])->assertOk();
    }

    public function test_tenant_with_elastic_account_sends_via_its_own_smtp(): void
    {
        $org = app(CurrentOrganization::class)->id();
        DB::table('organizations')->where('id', $org)->update(['is_operator' => false]);
        $this->elasticAccount(['username' => 'inquilino@smtp', 'password' => 'CLAVE-INQUILINO']);

        $mailer = app(TenantMailer::class)->forOrganization((string) $org);

        $this->assertNotNull($mailer);
        $this->assertSame('inquilino@smtp', config('mail.mailers.hub_tenant.username'));
        $this->assertSame('CLAVE-INQUILINO', config('mail.mailers.hub_tenant.password'));
    }

    public function test_operator_organization_uses_default_mailer(): void
    {
        $org = app(CurrentOrganization::class)->id();
        DB::table('organizations')->where('id', $org)->update(['is_operator' => true]);
        $this->elasticAccount(['username' => 'operadora@smtp', 'password' => 'X']);

        // La operadora nunca sale por una cuenta de inquilino: usa el mailer por defecto.
        $this->assertNull(app(TenantMailer::class)->forOrganization((string) $org));
    }

    public function test_tenant_without_account_uses_default_mailer(): void
    {
        $org = app(CurrentOrganization::class)->id();
        DB::table('organizations')->where('id', $org)->update(['is_operator' => false]);

        $this->assertNull(app(TenantMailer::class)->forOrganization((string) $org));
    }
}
