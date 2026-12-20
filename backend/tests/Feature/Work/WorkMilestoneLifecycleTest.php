<?php

declare(strict_types=1);

namespace Tests\Feature\Work;

use App\Models\User;
use App\Modules\Identity\Services\Totp;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Hitos de proyectos a medida, Tramo 6 (§30, RN-WRK-001 a RN-WRK-004): activar, entregar, aceptar con acta y facturar.
 */
final class WorkMilestoneLifecycleTest extends IdentityTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    private string $operatorOrg;
    private int $key = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $operator = $this->makeUser(['superadmin'], self::PASSWORD, mfa: true);
        $this->operatorOrg = (string) $operator->organization_id;
    }

    private function key(): array { return ['Idempotency-Key' => 'project-quote-'.(++$this->key).'-'.Str::random(8)]; }

    /** @param list<string> $features @return array{0:User,1:TenantAccount} */
    private function makeTenant(array $features = ['custom_projects']): array
    {
        app(CurrentOrganization::class)->set($this->operatorOrg);
        $suffix = strtolower(Str::random(6));
        $plan = SaasPlan::query()->create([
            'code' => 'plan-'.$suffix, 'name' => 'Plan '.$suffix, 'price_minor' => 9900, 'currency' => 'PEN', 'features' => $features,
        ]);
        $result = app(TenantProvisioner::class)->create([
            'name' => 'Agencia '.$suffix, 'slug' => 'agencia-'.$suffix, 'admin_name' => 'Admin '.$suffix,
            'admin_email' => 'admin-'.$suffix.'@agencia.test', 'saas_plan_id' => $plan->id, 'skip_account' => true,
        ]);
        $admin = $result['admin'];
        $admin->forceFill(['must_change_password' => false, 'mfa_secret' => Totp::generateSecret(), 'mfa_method' => 'totp', 'mfa_enabled_at' => now()])->save();

        app(CurrentOrganization::class)->set($this->operatorOrg);
        $account = TenantAccount::query()->create([
            'tenant_organization_id' => $result['organization']->id, 'legal_name' => 'Agencia '.$suffix.' SAC',
            'country' => 'PE', 'contact_name' => 'Admin '.$suffix, 'contact_email' => 'admin-'.$suffix.'@agencia.test',
            'subdomain' => 'agencia'.$suffix, 'saas_plan_id' => $plan->id, 'billing_cycle' => 'monthly',
            'status' => 'active', 'activated_at' => now(),
        ]);

        return [$admin->refresh(), $account->refresh()];
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        app(CurrentOrganization::class)->set((string) $user->organization_id);
        $this->actingAs($user);
    }

    private function grantAddon(string $accountId, string $featureCode): void
    {
        $addonId = (string) Str::uuid();
        DB::table('saas_addons')->insert([
            'id' => $addonId, 'organization_id' => $this->operatorOrg, 'code' => 'feat-'.substr($addonId, 0, 8),
            'name' => 'Función', 'kind' => 'feature', 'feature_code' => $featureCode,
            'price_minor' => 0, 'currency' => 'USD', 'billing_period' => 'one_time', 'status' => 'active',
        ]);
        DB::table('tenant_addons')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->operatorOrg, 'tenant_account_id' => $accountId,
            'saas_addon_id' => $addonId, 'quantity' => 1, 'status' => 'active', 'starts_at' => now(),
        ]);
    }

    /** Marca y cliente de la organización de la sesión (por la API, como en QuotesTest). @return array{brand:string,customer:string} */
    private function party(): array
    {
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad '.Str::random(5).' SAC', 'tax_id' => '20'.random_int(100000000, 999999999)])->assertCreated()->json('data.id');
        $brand = $this->postJson('/api/v1/admin/brands', ['code' => 'b'.strtolower(Str::random(6)), 'name' => 'Marca', 'portal_domain' => strtolower(Str::random(8)).'.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
        $customer = $this->postJson('/api/v1/admin/customers', ['type' => 'company', 'legal_name' => 'Cliente Proyecto SAC', 'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $brand])->assertCreated()->json('data.id');

        return ['brand' => $brand, 'customer' => $customer];
    }

    /** @return array<string, mixed> */
    /** @return array<string, mixed> */
    private function payload(array $party, array $extra = []): array
    {
        return $extra + [
            'brand_id' => $party['brand'], 'customer_id' => $party['customer'], 'currency' => 'PEN', 'project_name' => 'Respaldo a medida',
            'phases' => [
                ['name' => 'Diseño', 'amount_minor' => 300000, 'hours' => 40, 'activation' => 'always'],
                ['name' => 'Protección de borde', 'amount_minor' => 150000, 'hours' => 12, 'activation' => 'on_trigger', 'trigger_description' => 'Tráfico sobre el umbral'],
                ['name' => 'Implementación', 'amount_minor' => 500000, 'activation' => 'always'],
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function scenarios(): array
    {
        return [
            ['name' => 'Respaldo diario', 'service_amount' => ['amount_minor' => 100000, 'currency' => 'PEN'], 'is_recommended' => false],
            ['name' => 'Replicación continua', 'service_amount' => ['amount_minor' => 250000, 'currency' => 'PEN'], 'is_recommended' => true],
        ];
    }

    /** Crea y envía una propuesta; devuelve su JSON. @return array<string, mixed> */
    private function sent(array $party, array $extra = []): array
    {
        $quote = $this->postJson('/api/v1/admin/project-quotes', $this->payload($party, $extra), $this->key())->assertCreated()->json('data');

        return $this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/send', ['version' => $quote['version']])->assertOk()->json('data');
    }

    /** Propuesta aceptada con su proyecto; series de factura y boleta listas. @return array{0:User,1:list<object>,2:array<string,string>} */
    private function acceptedProject(): array
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        DB::table('tax_rates')->insert(['organization_id' => $admin->organization_id, 'code' => 'igv', 'name' => 'IGV', 'rate_percent' => '18.0000', 'effective_from' => '2011-03-01']);
        $party = $this->party();
        $quote = $this->sent($party);
        $this->postJson('/api/v1/admin/quotes/'.$quote['id'].'/accept', ['version' => $quote['version']])->assertOk();
        $entity = DB::table('brands')->where('id', $party['brand'])->value('default_legal_entity_id');
        foreach (['invoice' => 'F001', 'receipt' => 'B001'] as $type => $series) {
            DB::table('document_series')->insert(['id' => (string) Str::uuid(), 'organization_id' => $admin->organization_id, 'legal_entity_id' => $entity, 'document_type' => $type, 'series' => $series]);
        }
        $project = DB::table('work_projects')->where('quote_id', $quote['id'])->first();

        return [$admin, DB::table('work_milestones')->where('work_project_id', $project->id)->orderBy('sort_order')->get()->all(), $party];
    }

    private function file(string $orgId): string
    {
        $id = (string) Str::uuid();
        DB::table('files')->insert(['id' => $id, 'organization_id' => $orgId, 'disk' => 'local', 'path' => $orgId.'/acta.pdf', 'original_name' => 'acta.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 100]);

        return $id;
    }

    private function url(object $m, string $action): string { return '/api/v1/admin/work-milestones/'.$m->id.'/'.$action; }

    public function test_activate_deliver_accept_with_acta_invoices_exactly_once(): void
    {
        [$admin, $ms] = $this->acceptedProject();
        $first = $ms[0]; // "always", ya activo
        $this->assertSame('active', $first->status);

        $this->postJson($this->url($first, 'deliver'), [], $this->key())->assertOk()->assertJsonPath('data.status', 'delivered');
        $accepted = $this->postJson($this->url($first, 'accept'), ['acceptance_file_id' => $this->file((string) $admin->organization_id)], $this->key())->assertOk()->json('data');
        $this->assertSame('accepted', $accepted['status']);
        $this->assertNotNull($accepted['invoice_id']);
        $this->assertSame(['amount_minor' => 300000, 'currency' => 'PEN'], $accepted['amount']);
        $this->assertNotNull($accepted['support_until']);

        $invoice = DB::table('invoices')->where('id', $accepted['invoice_id'])->first();
        $this->assertSame('issued', $invoice->status);
        $this->assertNotNull($invoice->number);
        $this->assertSame(300000, (int) $invoice->subtotal_minor);
        $this->assertSame('PEN', trim($invoice->currency));
        $this->assertSame('Fase 1: Diseño', DB::table('invoice_items')->where('invoice_id', $invoice->id)->value('description'));
        $this->assertSame(1, DB::table('invoices')->count());
        $this->assertSame(1, DB::table('audit_events')->where('action', 'work_milestone.accepted')->count());
    }

    public function test_accepting_twice_does_not_issue_a_second_invoice(): void
    {
        [$admin, $ms] = $this->acceptedProject();
        $file = $this->file((string) $admin->organization_id);
        $this->postJson($this->url($ms[0], 'deliver'), [], $this->key())->assertOk();
        $one = $this->postJson($this->url($ms[0], 'accept'), ['acceptance_file_id' => $file], $this->key())->assertOk()->json('data');
        $two = $this->postJson($this->url($ms[0], 'accept'), ['acceptance_file_id' => $file], $this->key())->assertOk()->json('data');
        $this->assertSame($one['invoice_id'], $two['invoice_id']);
        $this->assertSame(1, DB::table('invoices')->count());
        $this->assertSame(1, DB::table('work_milestones')->whereNotNull('invoice_id')->count());
    }

    public function test_billing_contract_is_idempotent_by_milestone(): void
    {
        [$admin, $ms, $party] = $this->acceptedProject();
        $invoicer = app(\App\Modules\Billing\Contracts\MilestoneInvoicer::class);
        $charge = ['customer_id' => $party['customer'], 'currency' => 'PEN', 'description' => 'Fase 1: X', 'amount_minor' => 1000, 'reference_id' => (string) $ms[0]->id];
        $a = $invoicer->invoiceOneTimeCharge($charge);
        $b = $invoicer->invoiceOneTimeCharge($charge);
        $this->assertTrue($a['created']);
        $this->assertFalse($b['created']);
        $this->assertSame($a['invoice_id'], $b['invoice_id']);
        $this->assertSame(1, DB::table('invoices')->count());
    }

    public function test_accept_without_acta_or_without_delivery_is_rejected(): void
    {
        [$admin, $ms] = $this->acceptedProject();
        $this->assertProblem($this->postJson($this->url($ms[0], 'accept'), [], $this->key()), 422, 'validation_failed');
        // Aún no entregado: 409.
        $this->assertProblem($this->postJson($this->url($ms[0], 'accept'), ['acceptance_file_id' => $this->file((string) $admin->organization_id)], $this->key()), 409, 'invalid_transition');
        $this->postJson($this->url($ms[0], 'deliver'), [], $this->key())->assertOk();
        $this->assertProblem($this->postJson($this->url($ms[0], 'accept'), ['acceptance_file_id' => (string) Str::uuid()], $this->key()), 422, 'validation_failed');
        $this->assertSame('delivered', DB::table('work_milestones')->where('id', $ms[0]->id)->value('status'));
        $this->assertSame(0, DB::table('invoices')->count());
    }

    public function test_conditional_milestone_needs_a_reason_to_activate(): void
    {
        [$admin, $ms] = $this->acceptedProject();
        $conditional = $ms[1];
        $this->assertSame('pending', $conditional->status);
        $this->assertProblem($this->postJson($this->url($conditional, 'activate'), [], $this->key()), 422, 'validation_failed');
        $this->assertProblem($this->postJson($this->url($conditional, 'activate'), ['reason' => '  '], $this->key()), 422, 'validation_failed');
        $ok = $this->postJson($this->url($conditional, 'activate'), ['reason' => 'El tráfico superó el umbral'], $this->key())->assertOk()->json('data');
        $this->assertSame('active', $ok['status']);
        $this->assertSame('El tráfico superó el umbral', $ok['activation_reason']);
        // Una fase "always" pendiente se activa sin motivo.
        $this->postJson($this->url($ms[2], 'activate'), [], $this->key())->assertOk()->assertJsonPath('data.status', 'active');
        // Activar de nuevo: transición inválida.
        $this->assertProblem($this->postJson($this->url($conditional, 'activate'), ['reason' => 'otra vez'], $this->key()), 409, 'invalid_transition');
    }

    public function test_skip_needs_a_reason_and_is_never_invoiced(): void
    {
        [$admin, $ms] = $this->acceptedProject();
        $this->assertProblem($this->postJson($this->url($ms[1], 'skip'), [], $this->key()), 422, 'validation_failed');
        $this->postJson($this->url($ms[1], 'skip'), ['reason' => 'El cliente no lo necesita'], $this->key())->assertOk()->assertJsonPath('data.status', 'skipped');
        $this->assertSame(0, DB::table('invoices')->count());
        $this->assertProblem($this->postJson($this->url($ms[1], 'activate'), ['reason' => 'x'], $this->key()), 409, 'invalid_transition');
    }

    public function test_project_completes_when_every_milestone_is_accepted_or_skipped(): void
    {
        [$admin, $ms] = $this->acceptedProject();
        $file = $this->file((string) $admin->organization_id);
        $this->postJson($this->url($ms[1], 'skip'), ['reason' => 'No aplica'], $this->key())->assertOk();
        foreach ([$ms[0], $ms[2]] as $m) {
            if ($m->status === 'pending') {
                $this->postJson($this->url($m, 'activate'), [], $this->key())->assertOk();
            }
            $this->postJson($this->url($m, 'deliver'), [], $this->key())->assertOk();
            $this->postJson($this->url($m, 'accept'), ['acceptance_file_id' => $file], $this->key())->assertOk();
        }
        $project = DB::table('work_projects')->where('id', $ms[0]->work_project_id)->first();
        $this->assertSame('completed', $project->status);
        $this->assertNotNull($project->golive_support_until);
        $this->assertSame(2, DB::table('invoices')->count());
        $this->assertSame([300000, 500000], DB::table('invoices')->orderBy('subtotal_minor')->pluck('subtotal_minor')->map(fn ($v) => (int) $v)->all());
    }

    public function test_list_returns_the_project_milestones(): void
    {
        [$admin, $ms] = $this->acceptedProject();
        $rows = $this->getJson('/api/v1/admin/work-projects/'.$ms[0]->work_project_id.'/milestones')->assertOk()->json('data');
        $this->assertSame(['Diseño', 'Protección de borde', 'Implementación'], array_column($rows, 'name'));
        $this->assertSame(500000, $rows[2]['amount']['amount_minor']);
    }

    public function test_support_can_deliver_but_cannot_accept(): void
    {
        [$admin, $ms] = $this->acceptedProject();
        $this->postJson($this->url($ms[0], 'deliver'), [], $this->key())->assertOk();
        $file = $this->file((string) $admin->organization_id);
        $this->actAs($this->makeUser(['support'], self::PASSWORD, mfa: true));
        $this->postJson($this->url($ms[0], 'accept'), ['acceptance_file_id' => $file], $this->key())->assertForbidden();
        $this->assertSame('delivered', DB::table('work_milestones')->where('id', $ms[0]->id)->value('status'));
        $this->assertSame(0, DB::table('invoices')->count());
    }

    public function test_user_without_permissions_gets_403(): void
    {
        [$admin, $ms] = $this->acceptedProject();
        $this->actAs($this->makeUser([], self::PASSWORD, mfa: true));
        $this->postJson($this->url($ms[1], 'activate'), ['reason' => 'x'], $this->key())->assertForbidden();
        $this->postJson($this->url($ms[1], 'skip'), ['reason' => 'x'], $this->key())->assertForbidden();
        $this->getJson('/api/v1/admin/work-projects/'.$ms[0]->work_project_id.'/milestones')->assertForbidden();
    }

    public function test_another_organization_cannot_touch_the_milestones(): void
    {
        [$adminA, $ms] = $this->acceptedProject();
        [$adminB] = $this->makeTenant();
        $this->actAs($adminB);
        foreach (['activate', 'deliver', 'skip'] as $action) {
            $this->postJson($this->url($ms[1], $action), ['reason' => 'x'], $this->key())->assertNotFound();
        }
        $this->postJson($this->url($ms[0], 'accept'), ['acceptance_file_id' => (string) Str::uuid()], $this->key())->assertNotFound();
        $this->getJson('/api/v1/admin/work-projects/'.$ms[0]->work_project_id.'/milestones')->assertNotFound();
        $this->assertSame('pending', DB::table('work_milestones')->where('id', $ms[1]->id)->value('status'));
    }
}
