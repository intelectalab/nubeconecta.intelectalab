<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Modules\Identity\Services\Totp;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Propuestas de proyecto a medida, Tramo 1 (§30, RN-SAL-012): cotización kind=project
 * con fases y alcance, gateada por la función `custom_projects`.
 */
final class ProjectQuotesTest extends IdentityTestCase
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

    /** @return list<array<string, mixed>> */
    private function threePhases(): array
    {
        return [
            ['name' => 'Descubrimiento', 'min_weeks' => 1, 'max_weeks' => 2, 'hours' => '40', 'amount_minor' => 300000, 'activation' => 'always',
                'items' => [['component' => 'Taller', 'activities' => "Levantamiento\nPriorización", 'hours' => '16']]],
            ['name' => 'Migración de datos', 'min_weeks' => 2, 'max_weeks' => 4, 'hours' => '80', 'amount_minor' => 500000, 'activation' => 'on_trigger',
                'trigger_description' => 'Si el cliente aporta datos históricos'],
            ['name' => 'Capacitación', 'min_weeks' => 1, 'max_weeks' => 1, 'amount_minor' => 120050, 'activation' => 'optional'],
        ];
    }

    /** @param array<string, mixed> $extra */
    private function payload(array $party, array $extra = []): array
    {
        return $extra + [
            'brand_id' => $party['brand'], 'customer_id' => $party['customer'], 'currency' => 'PEN',
            'project_name' => 'Portal a medida', 'service_label' => 'Desarrollo', 'modality' => 'Precio por fases',
            'issued_on' => '2026-12-01', 'phases' => $this->threePhases(),
        ];
    }

    /** @return array<string, mixed> */
    private function createProject(array $party, array $extra = []): array
    {
        return $this->postJson('/api/v1/admin/project-quotes', $this->payload($party, $extra), $this->key())->assertCreated()->json('data');
    }

    public function test_without_the_feature_creating_is_403_and_with_it_by_plan_or_addon_is_201(): void
    {
        [$admin] = $this->makeTenant([]);
        $this->actAs($admin);
        $party = $this->party();
        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes', $this->payload($party), $this->key()), 403, 'feature_not_in_plan');

        [$byPlan] = $this->makeTenant(['custom_projects']);
        $this->actAs($byPlan);
        $this->createProject($this->party());

        [$byAddon, $account] = $this->makeTenant([]);
        $this->grantAddon($account->id, 'custom_projects');
        $this->actAs($byAddon);
        $this->createProject($this->party());
    }

    public function test_catalog_items_are_rejected_with_422(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $party = $this->party();

        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes', $this->payload($party, [
            'items' => [['description' => 'Hosting', 'charge_type' => 'one_time', 'quantity' => 1, 'unit_price_minor' => 100]],
        ]), $this->key()), 422, 'validation_failed');
        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes', $this->payload($party, ['product_id' => (string) Str::uuid()]), $this->key()), 422, 'validation_failed');
        $phases = $this->threePhases();
        $phases[0]['product_id'] = (string) Str::uuid();
        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes', $this->payload($party, ['phases' => $phases]), $this->key()), 422, 'validation_failed');
        $this->assertSame(0, DB::table('quotes')->where('kind', 'project')->count());
    }

    public function test_total_is_the_sum_of_phases_and_conditional_subtotal_is_marked(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->createProject($this->party());

        $this->assertSame('project', $quote['kind']);
        $this->assertMatchesRegularExpression('/^COT-\d{6}$/', $quote['number']);
        $version = $quote['current_version_data'];
        $this->assertSame(920050, $version['one_time_total_minor']);
        $this->assertSame(0, $version['recurring_total_minor']);
        $this->assertSame(920050, $version['total_minor']);
        $this->assertSame(620050, $version['conditional_subtotal_minor']);
        $this->assertSame(300000, $version['committed_subtotal_minor']);
        $this->assertSame('Portal a medida', $version['project_name']);
        $this->assertSame(['Descubrimiento', 'Migración de datos', 'Capacitación'], array_column($version['phases'], 'name'));
        $this->assertSame([1, 2, 3], array_column($version['phases'], 'code'));
        $this->assertSame('Levantamiento'."\n".'Priorización', $version['phases'][0]['items'][0]['activities']);

        $this->getJson('/api/v1/admin/project-quotes/'.$quote['id'])->assertOk()->assertJsonPath('data.current_version_data.total_minor', 920050);
        $this->getJson('/api/v1/admin/project-quotes?filter[status]=draft')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_phase_validation_returns_422(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $party = $this->party();

        // on_trigger sin condición
        $phases = $this->threePhases();
        unset($phases[1]['trigger_description']);
        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes', $this->payload($party, ['phases' => $phases]), $this->key()), 422, 'validation_failed');
        // semanas máximas menores que las mínimas
        $phases = $this->threePhases();
        $phases[0]['min_weeks'] = 5;
        $phases[0]['max_weeks'] = 2;
        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes', $this->payload($party, ['phases' => $phases]), $this->key()), 422, 'validation_failed');
        // activación inválida y sin fases
        $phases = $this->threePhases();
        $phases[0]['activation'] = 'maybe';
        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes', $this->payload($party, ['phases' => $phases]), $this->key()), 422, 'validation_failed');
        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes', $this->payload($party, ['phases' => []]), $this->key()), 422, 'validation_failed');
        $this->assertSame(0, DB::table('quotes')->where('kind', 'project')->count());
    }

    public function test_editing_creates_a_new_version_and_a_sent_version_is_immutable(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->createProject($this->party());
        $v1PhaseIds = array_column($quote['current_version_data']['phases'], 'id');

        // PATCH sin fases: copia las vigentes a la versión nueva.
        $v2 = $this->patchJson('/api/v1/admin/project-quotes/'.$quote['id'], ['version' => $quote['version'], 'change_note' => 'Solo cabecera', 'project_name' => 'Portal v2'])
            ->assertOk()->assertJsonPath('data.current_version', 2)->json('data');
        $this->assertSame('Portal v2', $v2['current_version_data']['project_name']);
        $this->assertSame('Precio por fases', $v2['current_version_data']['modality']);
        $this->assertSame(920050, $v2['current_version_data']['total_minor']);
        $this->assertCount(3, $v2['current_version_data']['phases']);
        $this->assertNotEquals($v1PhaseIds, array_column($v2['current_version_data']['phases'], 'id'));

        // PATCH con fases nuevas: v3 cambia, v1 y v2 no.
        $phases = $this->threePhases();
        $phases[0]['amount_minor'] = 1000;
        $v3 = $this->patchJson('/api/v1/admin/project-quotes/'.$quote['id'], ['version' => $v2['version'], 'phases' => array_slice($phases, 0, 1)])
            ->assertOk()->assertJsonPath('data.current_version', 3)->json('data');
        $this->assertSame(1000, $v3['current_version_data']['total_minor']);
        $versionIds = DB::table('quote_versions')->where('quote_id', $quote['id'])->orderBy('version_number')->pluck('id')->all();
        $this->assertCount(3, $versionIds);
        $totals = [];
        foreach ($versionIds as $vid) {
            $totals[] = (int) DB::table('quote_phases')->where('quote_version_id', $vid)->sum('amount_minor');
        }
        $this->assertSame([920050, 920050, 1000], $totals);

        // Enviada: inmutable (editar → 409) y sus fases siguen intactas.
        $sent = $this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/send', ['version' => $v3['version']])->assertOk()->assertJsonPath('data.status', 'sent')->json('data');
        $this->assertProblem($this->patchJson('/api/v1/admin/project-quotes/'.$quote['id'], ['version' => $sent['version'], 'phases' => $this->threePhases()]), 409, 'invalid_transition');
        $this->assertSame(3, DB::table('quote_versions')->where('quote_id', $quote['id'])->count());
        $this->assertSame(1000, (int) DB::table('quote_phases')->where('quote_version_id', $versionIds[2])->sum('amount_minor'));
    }

    public function test_document_renders_html_and_pdf_with_phases_and_scope(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->createProject($this->party());
        $this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/send', ['version' => $quote['version']])->assertOk();

        $html = $this->get('/api/v1/admin/project-quotes/'.$quote['id'].'/document');
        $html->assertOk();
        $this->assertStringContainsString('Propuesta de proyecto', $html->getContent());
        $this->assertStringContainsString('Migración de datos', $html->getContent());
        $this->assertStringContainsString('Taller', $html->getContent());
        $this->assertStringContainsString('9,200.50', $html->getContent());

        $pdf = $this->get('/api/v1/admin/project-quotes/'.$quote['id'].'/document?format=pdf');
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_project_quotes_do_not_leak_into_standard_quote_endpoints(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->createProject($this->party());

        $this->getJson('/api/v1/admin/quotes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/quotes/'.$quote['id'])->assertNotFound();
        $this->postJson('/api/v1/admin/quotes/'.$quote['id'].'/send', ['version' => $quote['version']])->assertNotFound();
        $this->assertSame('draft', DB::table('quotes')->where('id', $quote['id'])->value('status'));
    }

    public function test_organizations_cannot_see_or_edit_each_others_proposals(): void
    {
        [$adminA] = $this->makeTenant();
        $this->actAs($adminA);
        $quote = $this->createProject($this->party());

        [$adminB] = $this->makeTenant();
        $this->actAs($adminB);
        $this->createProject($this->party());
        $this->getJson('/api/v1/admin/project-quotes')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/project-quotes/'.$quote['id'])->assertNotFound();
        $this->get('/api/v1/admin/project-quotes/'.$quote['id'].'/document')->assertNotFound();
        $this->patchJson('/api/v1/admin/project-quotes/'.$quote['id'], ['version' => 1, 'project_name' => 'X'])->assertNotFound();
        $this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/send', ['version' => 1])->assertNotFound();
    }

    public function test_after_the_feature_is_removed_proposals_are_read_only_and_exportable(): void
    {
        [$admin, $account] = $this->makeTenant([]);
        $this->grantAddon($account->id, 'custom_projects');
        $this->actAs($admin);
        $quote = $this->createProject($this->party());

        DB::table('tenant_addons')->where('tenant_account_id', $account->id)->update(['starts_at' => now()->subDays(3), 'ends_at' => now()->subDay()]);

        $this->getJson('/api/v1/admin/project-quotes')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/project-quotes/'.$quote['id'])->assertOk();
        $this->get('/api/v1/admin/project-quotes/'.$quote['id'].'/document?format=pdf')->assertOk();
        $this->assertProblem($this->patchJson('/api/v1/admin/project-quotes/'.$quote['id'], ['version' => $quote['version'], 'project_name' => 'X']), 403, 'feature_not_in_plan');
        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/send', ['version' => $quote['version']]), 403, 'feature_not_in_plan');
        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes', $this->payload(['brand' => (string) Str::uuid(), 'customer' => (string) Str::uuid()]), $this->key()), 403, 'feature_not_in_plan');
    }

    public function test_without_the_feature_and_without_proposals_reading_is_403(): void
    {
        [$admin] = $this->makeTenant([]);
        $this->actAs($admin);
        $this->assertProblem($this->getJson('/api/v1/admin/project-quotes'), 403, 'feature_not_in_plan');
    }

    /** @return list<array<string, mixed>> */
    private function clausesFromLibrary(): array
    {
        $a = $this->postJson('/api/v1/admin/proposal-clauses', ['kind' => 'excludes', 'body' => 'Texto original de exclusión.'])->assertCreated()->json('data');
        $b = $this->postJson('/api/v1/admin/proposal-clauses', ['kind' => 'condition', 'body' => 'Cada fase se factura al aceptarse.'])->assertCreated()->json('data');

        return [
            ['kind' => $a['kind'], 'body' => $a['body'], 'proposal_clause_id' => $a['id']],
            ['kind' => $b['kind'], 'body' => $b['body'], 'proposal_clause_id' => $b['id']],
        ];
    }

    public function test_clauses_are_an_immutable_copy_of_the_library(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $clauses = $this->clausesFromLibrary();
        $quote = $this->createProject($this->party(), ['clauses' => $clauses]);
        $this->assertCount(2, $quote['current_version_data']['clauses']);
        $this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/send', ['version' => $quote['version']])->assertOk();

        // Editar la biblioteca no cambia la propuesta enviada.
        $this->patchJson('/api/v1/admin/proposal-clauses/'.$clauses[0]['proposal_clause_id'], ['body' => 'Texto CAMBIADO en la biblioteca.'])->assertOk();
        $html = $this->get('/api/v1/admin/project-quotes/'.$quote['id'].'/document')->assertOk()->getContent();
        $this->assertStringContainsString('Texto original de exclusión.', $html);
        $this->assertStringNotContainsString('CAMBIADO', $html);
        $this->assertStringContainsString('No incluye', $html);
        $this->assertStringContainsString('Condiciones', $html);
        $this->get('/api/v1/admin/project-quotes/'.$quote['id'].'/document?format=pdf')->assertOk();
        $this->assertSame(['Texto original de exclusión.', 'Cada fase se factura al aceptarse.'], DB::table('quote_clauses')->orderBy('sort_order')->pluck('body')->all());

        // Borrarla de la biblioteca tampoco rompe la versión: solo pierde el rastro.
        $this->deleteJson('/api/v1/admin/proposal-clauses/'.$clauses[0]['proposal_clause_id'])->assertNoContent();
        $this->assertSame(2, DB::table('quote_clauses')->count());
        $this->assertSame(1, DB::table('quote_clauses')->whereNull('proposal_clause_id')->count());
        $this->assertStringContainsString('Texto original de exclusión.', $this->get('/api/v1/admin/project-quotes/'.$quote['id'].'/document')->getContent());
        $this->getJson('/api/v1/admin/project-quotes/'.$quote['id'])->assertOk()->assertJsonCount(2, 'data.current_version_data.clauses');
    }

    public function test_clauses_are_optional_validated_and_carried_to_new_versions(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $party = $this->party();
        $this->assertSame([], $this->createProject($party)['current_version_data']['clauses']);
        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes', $this->payload($party, ['clauses' => [['kind' => 'warranty', 'body' => 'x']]]), $this->key()), 422, 'validation_failed');

        $quote = $this->createProject($party, ['clauses' => $this->clausesFromLibrary()]);
        // PATCH sin `clauses`: se arrastran a la versión 2.
        $v2 = $this->patchJson('/api/v1/admin/project-quotes/'.$quote['id'], ['version' => $quote['version'], 'project_name' => 'Otro'])->assertOk()->json('data');
        $this->assertSame(2, $v2['current_version']);
        $this->assertSame(array_column($quote['current_version_data']['clauses'], 'body'), array_column($v2['current_version_data']['clauses'], 'body'));
        $this->assertSame(4, DB::table('quote_clauses')->count());
        // PATCH con `clauses`: reemplaza solo en la versión nueva.
        $v3 = $this->patchJson('/api/v1/admin/project-quotes/'.$quote['id'], ['version' => $v2['version'], 'clauses' => [['kind' => 'assumption', 'body' => 'Única.']]])->assertOk()->json('data');
        $this->assertSame(['Única.'], array_column($v3['current_version_data']['clauses'], 'body'));
        $this->assertSame(5, DB::table('quote_clauses')->count());
    }

    /** Inserta un archivo ya subido (como lo deja /admin/files) en la organización de la sesión. */
    private function uploadedFile(string $mime = 'image/png', string $scan = 'clean'): string
    {
        Storage::fake('local');
        $id = (string) Str::uuid();
        $path = 'organizations/x/plano-'.$id.'.png';
        Storage::disk('local')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        DB::table('files')->insert([
            'id' => $id, 'organization_id' => app(CurrentOrganization::class)->id(), 'disk' => 'local', 'path' => $path,
            'original_name' => 'plano.png', 'mime_type' => $mime, 'size_bytes' => 70, 'scan_status' => $scan, 'visibility' => 'internal',
        ]);

        return $id;
    }

    public function test_diagram_is_set_on_the_draft_carried_to_new_versions_and_frozen_when_sent(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->createProject($this->party());
        $this->assertSame(['diagram_missing'], $quote['warnings']);
        $file = $this->uploadedFile();

        $this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/diagram', ['source' => 'upload', 'file_id' => $file])
            ->assertOk()->assertJsonPath('data.id', $file);
        $this->assertSame($file, DB::table('quote_versions')->where('quote_id', $quote['id'])->where('version_number', 1)->value('diagram_file_id'));
        $this->assertSame(1, DB::table('audit_events')->where('action', 'quote.diagram_set')->count());

        // Nueva versión: arrastra el plano; la anterior conserva el suyo.
        $v2 = $this->patchJson('/api/v1/admin/project-quotes/'.$quote['id'], ['version' => $quote['version'], 'project_name' => 'Otro'])->assertOk()->json('data');
        $this->assertSame($file, $v2['current_version_data']['diagram_file_id']);
        $this->assertSame([], $v2['warnings']);
        $this->assertSame(2, DB::table('quote_versions')->where('diagram_file_id', $file)->count());

        // El documento incluye el plano; enviada, queda congelado (409).
        $this->assertStringContainsString('data:image/png;base64,', $this->get('/api/v1/admin/project-quotes/'.$quote['id'].'/document')->getContent());
        $sent = $this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/send', ['version' => $v2['version']])->assertOk()->json('data');
        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/diagram', ['source' => 'upload', 'file_id' => $this->uploadedFile()]), 409, 'invalid_transition');
        $this->assertSame($file, DB::table('quote_versions')->where('quote_id', $quote['id'])->where('version_number', 2)->value('diagram_file_id'));
        $this->assertSame($file, $sent['current_version_data']['diagram_file_id']);
    }

    public function test_diagram_validation_rejects_bad_source_and_files(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->createProject($this->party());
        $url = '/api/v1/admin/project-quotes/'.$quote['id'].'/diagram';
        $this->assertProblem($this->postJson($url, ['source' => 'architecture']), 422, 'validation_failed');
        $this->assertProblem($this->postJson($url, ['source' => 'upload']), 422, 'validation_failed');
        $this->assertProblem($this->postJson($url, ['source' => 'upload', 'file_id' => (string) Str::uuid()]), 422, 'validation_failed');
        $this->assertProblem($this->postJson($url, ['source' => 'upload', 'file_id' => $this->uploadedFile('text/plain')]), 422, 'validation_failed');
        $this->assertProblem($this->postJson($url, ['source' => 'upload', 'file_id' => $this->uploadedFile('image/png', 'infected')]), 422, 'validation_failed');
        $this->assertNull(DB::table('quote_versions')->where('quote_id', $quote['id'])->value('diagram_file_id'));
    }

    public function test_diagram_needs_the_feature_the_permission_and_stays_inside_the_organization(): void
    {
        [$adminA] = $this->makeTenant();
        $this->actAs($adminA);
        $quote = $this->createProject($this->party());
        $foreignFile = $this->uploadedFile();

        // Otra organización: ni la propuesta ni el archivo ajeno son alcanzables.
        [$adminB] = $this->makeTenant();
        $this->actAs($adminB);
        $this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/diagram', ['source' => 'upload', 'file_id' => $foreignFile])->assertNotFound();
        $own = $this->createProject($this->party());
        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes/'.$own['id'].'/diagram', ['source' => 'upload', 'file_id' => $foreignFile]), 422, 'validation_failed');

        // Sin la función: 403 feature_not_in_plan.
        [$noFeature] = $this->makeTenant([]);
        $this->actAs($noFeature);
        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/diagram', ['source' => 'upload', 'file_id' => $foreignFile]), 403, 'feature_not_in_plan');

        // Sin permiso sales.quote.update: 403.
        $this->actAs($this->makeUser(['support'], self::PASSWORD, mfa: true));
        $this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/diagram', ['source' => 'upload', 'file_id' => $foreignFile])->assertForbidden();
    }

    public function test_scenarios_and_support_ride_along_without_touching_the_total(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->createProject($this->party(), ['scenarios' => [
            ['name' => 'Base', 'service_amount' => ['amount_minor' => 99999, 'currency' => 'PEN'],
                'provider_estimate_min' => ['amount_minor' => 5000, 'currency' => 'USD'], 'provider_period' => 'monthly', 'is_recommended' => true],
        ]]);
        $version = $quote['current_version_data'];
        $this->assertSame(920050, $version['total_minor']);
        $this->assertSame(920050, $version['one_time_total_minor']);
        $this->assertSame(1, count($version['scenarios']));
        $this->assertSame(7, $version['support_days_per_phase']);
        $this->assertSame(3, $version['golive_support_months']);
    }
}
