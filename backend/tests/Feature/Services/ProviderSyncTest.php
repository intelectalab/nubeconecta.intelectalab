<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Modules\Inventory\Contracts\WhmGateway;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Modules\Services\Jobs\SyncProviderAfterStatusChange;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\FakeOrgGateways;

/** WHM simulado: registra cada orden; nunca toca un servidor real. */
final class RecordingWhmGateway implements WhmGateway
{
    /** @var list<array{0: string, 1: string}> */
    public array $calls = [];

    public bool $ok = true;

    private function record(string $method, string $user): array
    {
        $this->calls[] = [$method, $user];

        return $this->ok ? ['ok' => true, 'external_id' => $user] : ['ok' => false, 'error' => 'cuenta bloqueada'];
    }

    public function createAccount(array $params): array { return $this->record('create', $params['username']); }

    public function suspendAccount(string $username): array { return $this->record('suspend', $username); }

    public function unsuspendAccount(string $username): array { return $this->record('unsuspend', $username); }

    public function changePackage(string $username, string $package): array { return $this->record('package', $username); }

    public function terminateAccount(string $username): array { return $this->record('terminate', $username); }

    public function accountSummary(string $username): ?array { return null; }

    public function createUserSession(string $username, string $service = 'cpaneld'): array { return ['ok' => true, 'url' => 'https://fake.test/']; }
}

/** RN-SRV-002, RN-SRV-005, RN-SRV-006, RN-BIL-038 y RN-BIL-040. */
final class ProviderSyncTest extends SalesFlowTestCase
{
    private RecordingWhmGateway $whm;

    private function connectWhm(): void
    {
        $this->whm = new RecordingWhmGateway;
        $this->app->bind(OrgConnectorGateways::class, fn () => new FakeOrgGateways(whm: $this->whm));
    }

    /** Servicio activo con cuenta de cPanel enlazada. @return array{0: string, 1: string} servicio y pedido */
    private function activeHosting(bool $account = true): array
    {
        $order = $this->approvedOrder(items: [['plan_id' => $this->monthly, 'quantity' => 1]]);
        $id = (string) DB::table('services')->where('plan_id', $this->monthly)->orderByDesc('created_at')->value('id');
        $this->postJson("/api/v1/admin/services/{$id}/activate", [], $this->key())->assertOk();
        if ($account) {
            $resource = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => 'nodo'])->assertCreated()->json('data.id');
            $node = $this->postJson('/api/v1/admin/hosting-nodes', ['resource_id' => $resource, 'kind' => 'reseller', 'hostname' => 'nodo.example.test'])->assertCreated()->json('data.id');
            DB::table('hosting_accounts')->insert(['id' => (string) Str::uuid(), 'organization_id' => DB::table('organizations')->value('id'), 'hosting_node_id' => $node, 'username' => 'mitienda', 'primary_domain' => 'mitienda.example.test', 'service_id' => $id, 'customer_id' => $this->rucCustomer, 'status' => 'active']);
        }

        return [$id, (string) $order['id']];
    }

    private function move(string $id, string $action): void
    {
        $this->postJson("/api/v1/admin/services/{$id}/{$action}", ['reason' => 'Prueba'], $this->key())->assertOk();
    }

    public function test_suspend_and_reactivate_reach_the_hosting_account(): void
    {
        $this->connectWhm();
        [$id] = $this->activeHosting();

        $this->move($id, 'suspend');
        $this->assertSame([['suspend', 'mitienda']], $this->whm->calls);
        $this->assertSame('suspended', DB::table('hosting_accounts')->where('service_id', $id)->value('status'));

        $this->move($id, 'reactivate');
        $this->assertSame(['unsuspend', 'mitienda'], $this->whm->calls[1]);
        $this->assertSame('active', DB::table('hosting_accounts')->where('service_id', $id)->value('status'));
        // Suspender y reactivar con éxito no debe dejar tareas (aparte de la tarea asistida de alta sin conector).
        $this->assertSame(0, DB::table('tasks')->whereRaw("coalesce(custom->>'kind', '') <> 'service_manual_provisioning'")->count());
        $this->assertTrue(DB::table('audit_events')->where('action', 'hosting_account.suspended')->exists());
    }

    public function test_cancel_suspends_but_never_deletes_and_leaves_a_task_with_approval(): void
    {
        $this->connectWhm();
        [$id] = $this->activeHosting();
        $this->move($id, 'cancel');

        $this->assertSame([['suspend', 'mitienda']], $this->whm->calls, 'Cancelar no debe borrar la cuenta.');
        $task = DB::table('tasks')->where('service_id', $id)->where('title', 'like', 'Dar de baja%')->first();
        $this->assertNotNull($task);
        $this->assertStringStartsWith('Dar de baja en el proveedor', $task->title);
        $this->assertTrue((bool) $task->requires_approval);
    }

    public function test_without_connector_or_when_provider_rejects_a_task_is_created(): void
    {
        [$id] = $this->activeHosting(); // sin cuenta WHM conectada
        $this->move($id, 'suspend');
        $this->assertStringContainsString('no tiene una cuenta WHM', (string) DB::table('tasks')->where('service_id', $id)->whereRaw("coalesce(custom->>'kind', '') <> 'service_manual_provisioning'")->value('description'));
        $this->assertSame('active', DB::table('hosting_accounts')->where('service_id', $id)->value('status'), 'No se marca suspendida una cuenta que sigue activa.');

        $this->connectWhm();
        $this->whm->ok = false;
        $this->move($id, 'reactivate');
        $this->assertSame(1, DB::table('tasks')->where('service_id', $id)->where('title', 'like', 'Reactivar%')->where('description', 'like', '%cuenta bloqueada%')->count());
    }

    public function test_stale_job_is_ignored_and_never_activated_service_creates_no_task(): void
    {
        $this->connectWhm();
        [$id] = $this->activeHosting();
        SyncProviderAfterStatusChange::dispatchSync(DB::table('organizations')->value('id'), $id, 'suspend'); // sigue activo
        $this->assertSame([], $this->whm->calls);

        $this->approvedOrder(items: [['plan_id' => $this->hourly, 'quantity' => 1]]);
        $pending = (string) DB::table('services')->where('plan_id', $this->hourly)->value('id');
        $this->move($pending, 'cancel');
        // Cancelar un servicio que nunca se activó no deja tarea (la única posible es la asistida de alta sin conector).
        $this->assertSame(0, DB::table('tasks')->whereRaw("coalesce(custom->>'kind', '') <> 'service_manual_provisioning'")->count());
    }

    /** @return array{0: string, 1: string} servicio suspendido por cobranza y su factura */
    private function suspendedByDunning(): array
    {
        $this->connectWhm();
        [$id, $order] = $this->activeHosting();
        $invoice = (string) DB::table('invoices')->whereRaw("custom->>'order_id' = ?", [$order])->value('id');
        $this->postJson("/api/v1/admin/invoices/{$invoice}/issue", [], $this->key())->assertOk();
        DB::table('invoices')->where('id', $invoice)->update(['due_date' => now()->subDays(2)->toDateString()]);
        $this->setting('billing.dunning.auto_suspend', true);
        $this->artisan('hub:billing:dunning')->assertSuccessful();

        return [$id, $invoice];
    }

    private function setting(string $key, mixed $value, string $scope = 'global', ?string $scopeId = null): void
    {
        $match = ['organization_id' => DB::table('organizations')->value('id'), 'key' => $key, 'scope_type' => $scope, 'scope_id' => $scopeId];
        if (DB::table('settings')->where($match)->update(['value' => json_encode($value)]) === 0) {
            DB::table('settings')->insert($match + ['id' => (string) Str::uuid(), 'value' => json_encode($value)]);
        }
        $this->app->forgetScopedInstances();
    }

    private function payAll(string $invoice): void
    {
        $method = DB::table('payment_methods')->where('code', 'bank_transfer')->value('id');
        $balance = (int) DB::table('invoices')->where('id', $invoice)->value('balance_minor');
        $this->postJson('/api/v1/admin/payments', ['customer_id' => $this->rucCustomer, 'payment_method_id' => $method, 'amount_minor' => $balance, 'currency' => 'PEN', 'received_at' => now()->toDateString(), 'validate' => true, 'allocations' => [['invoice_id' => $invoice, 'amount_minor' => $balance]]], $this->key())->assertSuccessful();
        $this->assertSame('paid', DB::table('invoices')->where('id', $invoice)->value('status'));
    }

    public function test_dunning_suspends_hosting_and_payment_reactivates_it(): void
    {
        [$id, $invoice] = $this->suspendedByDunning();
        $this->assertSame('suspended', DB::table('services')->where('id', $id)->value('status'));
        $this->assertSame([['suspend', 'mitienda']], $this->whm->calls);

        $this->payAll($invoice);
        $this->assertSame('active', DB::table('services')->where('id', $id)->value('status'));
        $this->assertSame(['unsuspend', 'mitienda'], $this->whm->calls[1]);
        $this->assertSame('payment', DB::table('service_status_history')->where('service_id', $id)->orderByDesc('occurred_at')->orderByDesc('id')->value('trigger_source'));
    }

    public function test_payment_does_not_reactivate_a_manual_suspension(): void
    {
        [$id, $order] = $this->activeHosting();
        $invoice = (string) DB::table('invoices')->whereRaw("custom->>'order_id' = ?", [$order])->value('id');
        $this->postJson("/api/v1/admin/invoices/{$invoice}/issue", [], $this->key())->assertOk();
        $this->move($id, 'suspend');
        $this->payAll($invoice);
        $this->assertSame('suspended', DB::table('services')->where('id', $id)->value('status'));
    }

    public function test_promise_and_exemption_stop_automatic_suspension(): void
    {
        [$id, $order] = $this->activeHosting(false);
        $invoice = (string) DB::table('invoices')->whereRaw("custom->>'order_id' = ?", [$order])->value('id');
        $this->postJson("/api/v1/admin/invoices/{$invoice}/issue", [], $this->key())->assertOk();
        DB::table('invoices')->where('id', $invoice)->update(['due_date' => now()->subDays(2)->toDateString()]);
        $org = DB::table('organizations')->value('id');
        DB::table('payment_promises')->insert(['id' => (string) Str::uuid(), 'organization_id' => $org, 'invoice_id' => $invoice, 'customer_id' => $this->rucCustomer, 'promised_date' => now()->addDays(3)->toDateString(), 'status' => 'open']);
        $this->setting('billing.dunning.auto_suspend', true);
        $this->artisan('hub:billing:dunning')->assertSuccessful();
        $this->assertSame('active', DB::table('services')->where('id', $id)->value('status'), 'Con compromiso vigente no se suspende.');

        DB::table('payment_promises')->update(['status' => 'broken', 'resolved_at' => now()]);
        $this->setting('services.suspension.exempt', true, 'customer', $this->rucCustomer);
        $this->artisan('hub:billing:dunning')->assertSuccessful();
        $this->assertSame('active', DB::table('services')->where('id', $id)->value('status'), 'Un cliente exento no se suspende.');

        DB::table('settings')->where('key', 'services.suspension.exempt')->delete();
        $this->artisan('hub:billing:dunning')->assertSuccessful();
        $this->assertSame('suspended', DB::table('services')->where('id', $id)->value('status'), 'Sin compromiso ni exención, sí.');
    }

    public function test_editing_the_sequence_changes_the_active_stages(): void
    {
        $service = app(\App\Modules\Billing\Services\CollectionsService::class);
        $this->assertGreaterThan(1, count($service->stages()));
        $this->setting('billing.dunning.default_sequence', ['stages' => [['code' => 'unica', 'timing' => 'before_due', 'days' => 5, 'actions' => ['send_notice'], 'channels' => ['email'], 'template' => 'dunning.renewal_notice']]]);
        $stages = app(\App\Modules\Billing\Services\CollectionsService::class)->stages();
        $this->assertSame([-5], array_map(fn ($s) => (int) $s->offset_days, $stages));
    }

    public function test_signed_contract_allows_activation(): void
    {
        DB::table('products')->where('id', $this->hostingProduct)->update(['requires_contract' => true]);
        $this->approvedOrder(items: [['plan_id' => $this->monthly, 'quantity' => 1]]);
        $id = (string) DB::table('services')->where('plan_id', $this->monthly)->value('id');
        $contract = ['id' => (string) Str::uuid(), 'organization_id' => DB::table('organizations')->value('id'), 'number' => 'CT-1', 'customer_id' => $this->rucCustomer, 'brand_id' => $this->brand, 'currency' => 'PEN', 'status' => 'sent', 'approved_at' => now()];
        DB::table('contracts')->insert($contract);
        $this->assertProblem($this->postJson("/api/v1/admin/services/{$id}/activate", [], $this->key()), 409, 'contract_required');

        DB::table('contracts')->update(['status' => 'signed_active', 'signed_at' => now(), 'ends_on' => now()->subDay()->toDateString()]);
        $this->assertProblem($this->postJson("/api/v1/admin/services/{$id}/activate", [], $this->key()), 409, 'contract_required');

        DB::table('contracts')->update(['ends_on' => now()->addYear()->toDateString()]);
        $this->postJson("/api/v1/admin/services/{$id}/activate", [], $this->key())->assertOk();
        $this->assertSame($contract['id'], DB::table('services')->where('id', $id)->value('contract_id'));
    }
}
