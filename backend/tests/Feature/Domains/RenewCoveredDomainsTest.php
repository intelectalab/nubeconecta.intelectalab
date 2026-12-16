<?php

declare(strict_types=1);

namespace Tests\Feature\Domains;

use App\Modules\Domains\Jobs\RenewCoveredDomains;
use App\Modules\Domains\Models\Domain;
use App\Modules\Domains\Services\RegistrarSyncService;
use App\Modules\Notifications\Services\UserNotifier;
use App\Modules\Providers\Models\Provider;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Settings\Services\SettingsResolver;
use App\Modules\Vault\Services\VaultService;
use App\Modules\Work\Services\TaskService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;

/**
 * Renovación interna de dominios cubiertos por la fecha comercial (RN-DOM-018):
 * un dominio cuyo servicio ya cubre el periodo se renueva solo en su fecha real,
 * sin factura al cliente, por API o con tarea asistida; si el servicio está
 * suspendido/cancelado no renueva y avisa a soporte; un reintento no duplica.
 */
final class RenewCoveredDomainsTest extends SalesFlowTestCase
{
    private string $org;

    private const OK_XML = '<?xml version="1.0"?><ApiResponse Status="OK" xmlns="http://api.namecheap.com/xml.response"><CommandResponse></CommandResponse></ApiResponse>';

    private const CREDS = ['api_user' => 'ncuser', 'api_key' => 'NC-SECRET', 'username' => 'ncuser', 'client_ip' => '1.2.3.4'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = (string) DB::table('organizations')->value('id');
    }

    private function account(bool $writeEnabled): ProviderAccount
    {
        $provider = Provider::query()->create(['code' => 'REG'.strtoupper(Str::random(4)), 'name' => 'Registrador', 'type' => 'registrar']);
        $account = ProviderAccount::query()->create([
            'provider_id' => $provider->id, 'label' => 'reg-'.Str::random(4),
            'connector' => 'namecheap', 'connector_enabled' => true, 'write_enabled' => $writeEnabled, 'status' => 'active',
        ]);
        app(VaultService::class)->storeConnectorCredentials('provider_account', (string) $account->id, 'api_token', 'Cred', self::CREDS);

        return $account;
    }

    /** Servicio del cliente RUC con fecha comercial posterior a la real del dominio (cubierto). */
    private function service(string $status, string $commercialDueDate): string
    {
        $id = (string) Str::uuid();
        DB::table('services')->insert([
            'id' => $id, 'organization_id' => $this->org, 'code' => 'SVC-'.strtoupper(Str::random(6)),
            'customer_id' => $this->rucCustomer, 'brand_id' => $this->brand, 'product_id' => $this->hostingProduct,
            'label' => 'Dominio del cliente', 'status' => $status, 'commercial_due_date' => $commercialDueDate,
            'activated_at' => $status === 'active' ? now() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function domain(ProviderAccount $account, string $serviceId, string $realExpiry): Domain
    {
        return Domain::query()->create([
            'name' => strtolower(Str::random(8)).'.com', 'tld' => 'com', 'provider_account_id' => $account->id,
            'customer_id' => $this->rucCustomer, 'service_id' => $serviceId, 'holder' => 'customer',
            'status' => 'active', 'registry_expires_at' => $realExpiry,
        ]);
    }

    /** @return array{evaluated:int,renewed:int,manual:int,skipped_suspended:int,alerts:int} */
    private function runJob(): array
    {
        app(CurrentOrganization::class)->set($this->org);

        return (new RenewCoveredDomains)->handle(
            app(RegistrarSyncService::class), app(TaskService::class), app(UserNotifier::class),
            app(AuditLogger::class), app(SettingsResolver::class), app(CurrentOrganization::class),
        );
    }

    public function test_covered_domain_without_api_opens_one_operation_and_manual_task(): void
    {
        $service = $this->service('active', now()->addYears(2)->toDateString());
        $domain = $this->domain($this->account(writeEnabled: false), $service, now()->addDays(10)->toDateString());

        $counts = $this->runJob();
        $this->assertSame(1, $counts['evaluated']);
        $this->assertSame(1, $counts['manual']);
        $this->assertSame(0, $counts['renewed']);

        $op = DB::table('domain_operations')->where('domain_id', $domain->id)->get();
        $this->assertCount(1, $op);
        $this->assertSame('renewal', $op[0]->type);
        $this->assertSame('requested', $op[0]->status);
        $this->assertNotNull($op[0]->task_id);
        $this->assertSame(1, DB::table('tasks')->where('id', $op[0]->task_id)->where('source_type', 'renewal')->count());

        // Reintento: no crea una segunda operación (idempotente por idempotency_key).
        $again = $this->runJob();
        $this->assertSame(0, $again['manual']);
        $this->assertSame(1, DB::table('domain_operations')->where('domain_id', $domain->id)->count());
    }

    public function test_covered_domain_with_api_renews_and_records_cost_without_invoice(): void
    {
        Http::fake(['*' => Http::response(self::OK_XML)]);
        $service = $this->service('active', now()->addYears(2)->toDateString());
        $domain = $this->domain($this->account(writeEnabled: true), $service, now()->addDays(5)->toDateString());

        $counts = $this->runJob();
        $this->assertSame(1, $counts['renewed']);

        $this->assertSame('completed', DB::table('domain_operations')->where('domain_id', $domain->id)->value('status'));
        // Costo del registrador registrado en el servicio, sin factura al cliente.
        $this->assertSame(1, DB::table('cost_allocations')->where('service_id', $service)->count());
        $this->assertSame(0, DB::table('invoices')->where('customer_id', $this->rucCustomer)->count());
    }

    public function test_suspended_service_does_not_renew_and_alerts_support_once(): void
    {
        $service = $this->service('suspended', now()->addYears(2)->toDateString());
        $domain = $this->domain($this->account(writeEnabled: false), $service, now()->addDays(10)->toDateString());

        $counts = $this->runJob();
        $this->assertSame(1, $counts['skipped_suspended']);
        $this->assertSame(1, $counts['alerts']);
        $this->assertSame(0, DB::table('domain_operations')->where('domain_id', $domain->id)->count());
        $this->assertSame(1, DB::table('user_notifications')->where('type', 'domain.covered_renewal_skipped')->count());

        // Dedupe: una segunda corrida no vuelve a avisar.
        $this->assertSame(0, $this->runJob()['alerts']);
    }

    public function test_not_covered_or_outside_window_is_ignored(): void
    {
        // Fuera de ventana (vence en 40 días, umbral 15): no se evalúa.
        $svcFar = $this->service('active', now()->addYears(2)->toDateString());
        $this->domain($this->account(writeEnabled: false), $svcFar, now()->addDays(40)->toDateString());
        // No cubierto: la fecha comercial es anterior a la real → excluido por la consulta.
        $svcUncovered = $this->service('active', now()->addDays(5)->toDateString());
        $this->domain($this->account(writeEnabled: false), $svcUncovered, now()->addDays(10)->toDateString());

        $counts = $this->runJob();
        $this->assertSame(0, $counts['evaluated']);
        $this->assertSame(0, DB::table('domain_operations')->count());
    }
}
