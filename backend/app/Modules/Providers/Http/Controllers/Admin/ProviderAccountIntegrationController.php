<?php

declare(strict_types=1);

namespace App\Modules\Providers\Http\Controllers\Admin;

use App\Modules\Domains\Connectors\RegistrarConnectorFactory;
use App\Modules\Domains\Services\RegistrarSyncService;
use App\Modules\Providers\Http\Resources\ProviderAccountResource;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Providers\Services\ProviderAccountService;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "Servicios externos": conecta una cuenta de proveedor con su conector por API.
 * Las credenciales las ingresa el admin y se guardan CIFRADAS en la Bóveda
 * (is_connector_credential); nunca se devuelven en claro. "Probar" y "Sincronizar"
 * leen la credencial de la Bóveda como lectura de sistema (bitácora connector_use).
 */
final class ProviderAccountIntegrationController
{
    public function __construct(
        private readonly ProviderAccountService $accounts,
        private readonly VaultService $vault,
        private readonly RegistrarSyncService $sync,
        private readonly RegistrarConnectorFactory $factory,
    ) {}

    /** Estado de integración de la cuenta + catálogo de conectores admitidos y sus campos. */
    public function show(string $id): JsonResponse
    {
        $account = $this->find($id);

        return response()->json([
            'data' => (new ProviderAccountResource($account->load('provider:id,code,name,type')))->resolve(),
            'meta' => [
                'has_credentials' => $this->vault->hasConnectorCredentials('provider_account', $account->id),
                'supported' => RegistrarConnectorFactory::CREDENTIAL_FIELDS,
            ],
        ]);
    }

    /** Guarda el conector, los interruptores y (opcional) las credenciales en la Bóveda. */
    public function update(Request $request, string $id): JsonResponse
    {
        $account = $this->find($id);
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'connector' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', RegistrarConnectorFactory::SUPPORTED)],
            'connector_enabled' => ['sometimes', 'boolean'],
            'write_enabled' => ['sometimes', 'boolean'],
            'credentials' => ['sometimes', 'nullable', 'array'],
            'credentials.*' => ['string', 'max:1000'],
        ]);

        $connector = $data['connector'] ?? $account->connector;

        // Si llegan credenciales, deben traer TODAS las llaves del conector elegido.
        if (! empty($data['credentials'])) {
            if (! $connector) {
                throw ProblemException::validation(['connector' => ['Elija un conector antes de guardar credenciales.']]);
            }
            $fields = $this->factory->credentialFields((string) $connector);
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
                $creds = array_intersect_key($data['credentials'], array_flip($this->factory->credentialFields((string) $connector)));
                $this->vault->storeConnectorCredentials(
                    'provider_account',
                    (string) $account->id,
                    'registrar',
                    trim("{$account->label} · {$connector}"),
                    $creds,
                    $creds['api_user'] ?? $creds['username'] ?? null,
                );
            }
        });

        return $this->show($id);
    }

    /** Prueba la conexión real y sella last_tested_at / last_test_result / capabilities. */
    public function test(string $id): JsonResponse
    {
        $account = $this->find($id);
        $result = $this->sync->testConnection($account);

        DB::table('provider_accounts')->where('id', $account->id)->update([
            'last_tested_at' => now(),
            'last_test_result' => json_encode($result, JSON_THROW_ON_ERROR),
            'capabilities' => json_encode($result['capabilities'] ?? [], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);

        return response()->json(['data' => $result]);
    }

    /** Sincroniza los dominios locales de la cuenta con el registrador (solo lectura). */
    public function sync(string $id): JsonResponse
    {
        $result = $this->sync->sync($this->find($id));

        return response()->json(['data' => $result]);
    }

    private function find(string $id): ProviderAccount
    {
        return ProviderAccount::query()->findOrFail($id);
    }
}
