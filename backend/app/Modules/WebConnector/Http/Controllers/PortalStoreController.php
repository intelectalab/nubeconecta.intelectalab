<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Controllers;

use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Support\PortalCustomer;
use App\Modules\Domains\Jobs\RegisterPurchasedDomain;
use App\Modules\Domains\Services\DomainTransferService;
use App\Modules\WebConnector\Services\CheckoutService;
use App\Modules\WebConnector\Services\DomainPurchaseService;
use App\Modules\WebConnector\Services\PortalStore;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** El cliente contrata desde su área: planes, dominios nuevos y traslados. Precios y disponibilidad los pone el servidor. */
final class PortalStoreController
{
    private const DOMAIN = ['required', 'string', 'max:253'];

    public function __construct(
        private readonly PortalStore $store,
        private readonly CheckoutService $checkout,
        private readonly DomainPurchaseService $domains,
        private readonly DomainTransferService $transfers,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $enabled = $this->store->enabled();
        $currency = $this->store->currency($customer);

        return response()->json(['data' => [
            'enabled' => $enabled, 'currency' => $currency, 'plans' => $enabled ? $this->store->plans($this->store->site($customer), $currency) : [],
            'domains_enabled' => $enabled && $this->domains->enabled(), 'transfers_enabled' => $enabled && $this->domains->transferEnabled(),
            'holder' => ['is_company' => $customer->tax_id_type === 'ruc', 'name' => $customer->legal_name, 'email' => $customer->email ?? $request->user()?->email, 'phone' => $customer->phone, 'address' => $customer->address, 'country' => $customer->country ?? 'PE'],
        ]]);
    }

    public function addons(Request $request): JsonResponse
    {
        $customer = $this->customer($request);

        return response()->json(['data' => $this->checkout->addonsFor($this->store->site($customer), $request->validate(['plan_id' => ['required', 'uuid']])['plan_id'], $this->store->currency($customer))]);
    }

    public function coupon(Request $request): JsonResponse
    {
        $data = $request->validate(['plan_id' => ['required', 'uuid'], 'coupon_code' => ['required', 'string', 'max:64']]);
        $customer = $this->customer($request);

        return response()->json(['data' => $this->checkout->previewCoupon($this->store->site($customer), $data + ['currency' => $this->store->currency($customer)])]);
    }

    public function plan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'uuid'], 'domain' => ['sometimes', 'nullable', 'string', 'max:253', 'regex:/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i'],
            'coupon_code' => ['sometimes', 'nullable', 'string', 'max:64'], 'addons' => ['sometimes', 'array', 'max:20'], 'addons.*' => ['uuid'], 'accept_terms' => ['accepted'],
        ], ['domain.regex' => 'Escriba el dominio completo, por ejemplo miempresa.com.', 'accept_terms.accepted' => 'Debe aceptar las condiciones para continuar.']);
        $this->store->assertEnabled();
        if (empty($data['domain']) && $this->store->planNeedsDomain($data['plan_id'])) {
            throw ProblemException::validation(['domain' => ['Escriba el dominio que usará con este plan.']]);
        }
        $customer = $this->customer($request);

        return response()->json(['data' => $this->checkout->purchase($this->store->site($customer), $data + $this->common($request, $customer), $customer)], 201);
    }

    public function domainQuote(Request $request): JsonResponse
    {
        $customer = $this->customer($request);

        return $this->fresh($this->domains->quote($this->store->site($customer), $request->validate(['domain' => self::DOMAIN])['domain'], $this->store->currency($customer)));
    }

    public function domain(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $data = $request->validate([
            'domain' => self::DOMAIN, 'holder_name' => [$customer->tax_id_type === 'ruc' ? 'required' : 'nullable', 'string', 'min:2', 'max:200'], 'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:25', 'regex:/^\+\d{1,3}[ .-]?\d[\d .-]{5,16}$/'], 'address' => ['required', 'string', 'min:4', 'max:200'], 'city' => ['required', 'string', 'min:2', 'max:100'],
            'state' => ['required', 'string', 'min:2', 'max:100'], 'postal_code' => ['required', 'string', 'max:20'], 'country' => ['required', 'string', 'regex:/^[A-Za-z]{2}$/'], 'accept_terms' => ['accepted'],
        ], ['phone.regex' => 'Escriba el teléfono con su código de país, por ejemplo +51 999888777.', 'accept_terms.accepted' => 'Debe aceptar las condiciones para continuar.']);
        $this->store->assertEnabled();
        $data['holder_name'] = ($data['holder_name'] ?? '') !== '' ? $data['holder_name'] : (string) $customer->legal_name;

        return response()->json(['data' => $this->domains->purchase($this->store->site($customer), $data + ['name' => (string) $customer->legal_name, 'doc_type' => $customer->tax_id_type, 'doc_number' => $customer->tax_id] + $this->common($request, $customer), $customer)], 201);
    }

    public function transferQuote(Request $request): JsonResponse
    {
        $customer = $this->customer($request);

        return $this->fresh($this->domains->transferQuote($this->store->site($customer), $request->validate(['domain' => self::DOMAIN])['domain'], $this->store->currency($customer)));
    }

    public function transfer(Request $request): JsonResponse
    {
        $data = $request->validate(['domain' => self::DOMAIN, 'auth_code' => ['required', 'string', 'min:4', 'max:100'], 'accept_terms' => ['accepted']], ['accept_terms.accepted' => 'Debe aceptar las condiciones para continuar.']);
        $this->store->assertEnabled();
        $customer = $this->customer($request);
        $c = $this->common($request, $customer);

        return response()->json(['data' => $this->domains->transfer($this->store->site($customer), $customer, $data['domain'], trim($data['auth_code']), $c['currency'], $c['idempotency_key'], $c['payer_email'])], 201);
    }

    public function transfers(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->transfers->forCustomer(PortalCustomer::id($request))]);
    }

    /** El código anterior falló o venció: el cliente manda otro y se vuelve a pedir el traslado. */
    public function authCode(Request $request, string $item): JsonResponse
    {
        $code = $request->validate(['auth_code' => ['required', 'string', 'min:4', 'max:100']])['auth_code'];
        $customerId = PortalCustomer::id($request);
        $row = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->where('order_items.id', $item)->where('orders.customer_id', $customerId)->first(['order_items.organization_id']);
        if ($row === null) {
            throw ProblemException::notFound();
        }
        $this->transfers->replaceCode($item, trim($code));
        RegisterPurchasedDomain::dispatch((string) $row->organization_id, $item);

        return response()->json(['data' => $this->transfers->forCustomer($customerId)]);
    }

    private function customer(Request $request): Customer
    {
        return Customer::query()->findOrFail(PortalCustomer::id($request));
    }

    /** @return array{currency: string, idempotency_key: string, payer_email: ?string} */
    private function common(Request $request, Customer $customer): array
    {
        return ['currency' => $this->store->currency($customer), 'idempotency_key' => (string) $request->header('Idempotency-Key'), 'payer_email' => $request->user()?->email];
    }

    /** @param array<string, mixed> $data */
    private function fresh(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
