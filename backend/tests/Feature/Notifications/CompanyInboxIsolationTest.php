<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Modules\Notifications\Mail\CompanyInboxMail;
use App\Modules\Notifications\Services\CompanyInboxNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Aislamiento del aviso interno (D-46): el aviso de un ticket/reclamo/formulario de un
 * cliente debe ir al buzón de la MARCA del inquilino, nunca al buzón global de la
 * operadora (NubeConecta). Un inquilino sin buzón de marca no filtra a la operadora.
 */
final class CompanyInboxIsolationTest extends IdentityTestCase
{
    private const OPERATOR_INBOX = 'operador@nubeconecta.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.support.company_inbox' => self::OPERATOR_INBOX]);
    }

    public function test_tenant_alert_goes_to_brand_inbox_not_operator(): void
    {
        Mail::fake();
        [$org, $brand] = $this->makeTenantBrand(supportEmail: 'soporte@marca-inquilino.test', emailFrom: 'no-reply@marca-inquilino.test');

        app(CompanyInboxNotifier::class)->notify('Nuevo ticket TIC-000001', ['Cliente: Ana'], 'ana@cliente.test', $brand, $org);

        Mail::assertQueued(CompanyInboxMail::class, function (CompanyInboxMail $mail) use ($org): bool {
            return $mail->hasTo('soporte@marca-inquilino.test')
                && ! $mail->hasTo(self::OPERATOR_INBOX)
                && $mail->organizationId === $org
                && $mail->fromAddress === 'no-reply@marca-inquilino.test';
        });
    }

    public function test_tenant_without_brand_inbox_does_not_leak_to_operator(): void
    {
        Mail::fake();
        [$org, $brand] = $this->makeTenantBrand(supportEmail: null, emailFrom: null);

        app(CompanyInboxNotifier::class)->notify('Nuevo ticket TIC-000002', ['Cliente: Beto'], 'beto@cliente.test', $brand, $org);

        // No hay buzón de marca: NO se envía al buzón de la operadora (no se filtra).
        Mail::assertNothingQueued();
    }

    public function test_operator_uses_global_inbox(): void
    {
        Mail::fake();
        $operator = (string) DB::table('organizations')->where('is_operator', true)->value('id');
        $this->assertNotSame('', $operator, 'El seeder debe dejar una organización operadora.');

        app(CompanyInboxNotifier::class)->notify('Aviso de la operadora', ['linea'], null, null, $operator);

        Mail::assertQueued(CompanyInboxMail::class, fn (CompanyInboxMail $mail): bool => $mail->hasTo(self::OPERATOR_INBOX));
    }

    /**
     * Crea una organización inquilina con su entidad legal y una marca.
     *
     * @return array{0: string, 1: string}  [organizationId, brandId]
     */
    private function makeTenantBrand(?string $supportEmail, ?string $emailFrom): array
    {
        $orgId = (string) Str::uuid();
        DB::table('organizations')->insert([
            'id' => $orgId, 'name' => 'Inquilino Demo', 'slug' => 'inquilino-'.Str::lower(Str::random(8)),
            'kind' => 'tenant', 'is_operator' => false,
        ]);

        $legalId = (string) Str::uuid();
        DB::table('legal_entities')->insert([
            'id' => $legalId, 'organization_id' => $orgId, 'legal_name' => 'Inquilino SAC', 'tax_id' => '20'.random_int(100000000, 999999999),
        ]);

        $brandId = (string) Str::uuid();
        DB::table('brands')->insert([
            'id' => $brandId, 'organization_id' => $orgId, 'code' => 'MARCA'.Str::upper(Str::random(3)), 'name' => 'Marca Inquilino',
            'default_legal_entity_id' => $legalId, 'support_email' => $supportEmail, 'email_from' => $emailFrom,
            'email_from_name' => $emailFrom !== null ? 'Marca Inquilino' : null,
        ]);

        return [$orgId, $brandId];
    }
}
