<?php

declare(strict_types=1);

namespace App\Modules\Domains\Http\Controllers;

use App\Modules\Domains\Services\DomainRegistrationService;
use App\Modules\Domains\Services\DomainTransferService;
use App\Modules\Domains\Services\PaidDomainOrder;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Registro y traslado de los dominios comprados en línea: estado, reintento y registro hecho a mano. */
final class DomainRegistrationController
{
    public function __construct(private readonly DomainRegistrationService $registrations, private readonly DomainTransferService $transfers) {}

    public function index(string $id): JsonResponse
    {
        return response()->json(['data' => $this->all($id)]);
    }

    public function retry(string $id, string $item): JsonResponse
    {
        $this->belongs($id, $item);
        $result = PaidDomainOrder::for($item)->attempt($item, true);

        return response()->json(['data' => $this->all($id), 'meta' => ['result' => $result['state'], 'message' => $result['message']]]);
    }

    public function complete(Request $request, string $id, string $item): JsonResponse
    {
        $data = $request->validate([
            'registry_expires_at' => ['required', 'date_format:Y-m-d', 'after:today', 'before:+11 years'],
            'provider_account_id' => ['sometimes', 'nullable', 'uuid'],
        ]);
        $this->belongs($id, $item);
        PaidDomainOrder::for($item)->completeManually($item, $data['registry_expires_at'], $data['provider_account_id'] ?? null);

        return response()->json(['data' => $this->all($id)]);
    }

    /** @return list<array<string, mixed>> */
    private function all(string $order): array
    {
        return [...$this->registrations->forOrder($order), ...$this->transfers->forOrder($order)];
    }

    private function belongs(string $order, string $item): void
    {
        if (! DB::table('order_items')->where('id', $item)->where('order_id', $order)->exists()) {
            throw ProblemException::notFound();
        }
    }
}
