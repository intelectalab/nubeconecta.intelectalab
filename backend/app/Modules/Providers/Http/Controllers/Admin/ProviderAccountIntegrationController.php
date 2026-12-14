<?php

declare(strict_types=1);

namespace App\Modules\Providers\Http\Controllers\Admin;

use App\Modules\Providers\Http\Resources\ProviderAccountResource;
use App\Modules\Providers\Integrations\ProviderConnectorCatalog;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Providers\Services\ProviderAccountService;
use App\Modules\Providers\Services\ProviderIntegrationManager;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "Servicios externos": conecta una cuenta de proveedor con su conector por API,
 * según el tipo de proveedor (registrador, hosting/WHM, servidores/Contabo). Las
 * credenciales las ingresa el admin y se guardan CIFRADAS en la Bóveda
 * (is_connector_credential); nunca se devuelven en claro. "Probar" y "Sincronizar"
 * leen la credencial de la Bóveda como lectura de sistema (bitácora connector_use).
 */
final class ProviderAccountIntegrationController
{
    public function __construct(
        private readonly ProviderAccountService $accounts,
        private readonly VaultService $vault,
        private readonly ProviderIntegrationManager $integrations,
    ) {}

    /** Estado de integración de la cuenta + catálogo de conectores admitidos para SU tipo. */
    public function show(string $id): JsonResponse
    {
        $account = $this->find($id);

        return response()->json([
            'data' => (new ProviderAccountResource($account))->resolve(),
            'meta' => [
                'has_credentials' => $this->vault->hasConnectorCredentials('provider_account', $account->id),
                'supported' => ProviderConnectorCatalog::supportedForType((string) $account->provider?->type),
            ],
        ]);
    }

    /** Guarda el conector, los interruptores y (opcional) las credenciales en la Bóveda. */
    public function update(Request $request, string $id): JsonResponse
    {
        $account = $this->find($id);
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'connector' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', ProviderConnectorCatalog::all())],
            'connector_enabled' => ['sometimes', 'boolean'],
            'write_enabled' => ['sometimes', 'boolean'],
            'credentials' => ['sometimes', 'nullable', 'array'],
            'credentials.*' => ['string', 'max:1000'],
        ]);

        $connector = $data['connector'] ?? $account->connector;
        $type = (string) $account->provider?->type;

        // El conector elegido debe aplicar al tipo de este proveedor.
        if ($connector && ! ProviderConnectorCatalog::allows((string) $connector, $type)) {
            throw ProblemException::validation(['connector' => ["El conector «{$connector}» no aplica a un proveedor de tipo «{$type}»."]]);
        }

        // Si llegan credenciales, deben traer TODAS las llaves del conector elegido.
        if (! empty($data['credentials'])) {
            if (! $connector) {
                throw ProblemException::validation(['connector' => ['Elija un conector antes de guardar credenciales.']]);
            }
            $fields = ProviderConnectorCatalog::fieldsFor((string) $connector);
            $missing = array_filter($fields, fn ($f) => trim((string) ($data['credentials'][$f] ?? '')) === '');
            if ($missing !== []) {
                throw ProblemException::validation(['credentials' => ['Faltan credenciales: '.implode(', ', $missing).'.']]);
            }
        }

        DB::transaction(function () use ($account, $data, $connector): void {
            $payload = ['version' => $data['version']];
            foreach (['connector', 'connector_enabled', 'write_enabled'] as $field) {
                if (array_key_exists($field, $data)) {
                    $payload[$field] = $data[$field];
                }
            }
            $this->accounts->update($account, $payload);

            if (! empty($data['credentials'])) {
                $this->integrations->storeCredentials($account, (string) $connector, $data['credentials']);
            }
        });

        return $this->show($id);
    }

    /** Prueba la conexión real y sella last_tested_at / last_test_result / capabilities. */
    public function test(string $id): JsonResponse
    {
        $account = $this->find($id);
        $result = $this->integrations->test($account);

        DB::table('provider_accounts')->where('id', $account->id)->update([
            'last_tested_at' => now(),
            'last_test_result' => json_encode($result, JSON_THROW_ON_ERROR),
            'capabilities' => json_encode($result['capabilities'] ?? [], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);

        return response()->json(['data' => $result]);
    }

    /** Sincroniza desde el proveedor (solo lectura; hoy solo registradores). */
    public function sync(string $id): JsonResponse
    {
        return response()->json(['data' => $this->integrations->sync($this->find($id))]);
    }

    private function find(string $id): ProviderAccount
    {
        return ProviderAccount::query()->with('provider:id,code,name,type')->findOrFail($id);
    }
}
