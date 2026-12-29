<?php

declare(strict_types=1);

namespace App\Modules\Providers\Services;

use App\Modules\Providers\Integrations\ProviderConnectorCatalog;
use App\Modules\Providers\Models\Provider;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;

/**
 * Conexión guiada de facturación electrónica (historia 556): el inquilino conecta su
 * proveedor (Nubefact recomendado, o SUNAT propio / SaaS propio) en un paso. El sistema
 * arma la cuenta de proveedor (tipo einvoice), guarda las credenciales CIFRADAS en la
 * Bóveda, prueba la conexión y, si pasa, la habilita. Reusa el mecanismo de «Servicios
 * externos». Las credenciales nunca se devuelven ni se registran.
 */
final class EInvoiceOnboardingService
{
    /** Conectores de facturación electrónica admitidos, en orden de recomendación. */
    public const CONNECTORS = ['nubefact', 'own_einvoice', 'sunat'];

    public function __construct(
        private readonly ProviderIntegrationManager $integrations,
        private readonly VaultService $vault,
        private readonly CurrentOrganization $organization,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array<string, mixed> */
    public function status(): array
    {
        $account = $this->account();
        $hasCreds = $account !== null && $this->vault->hasConnectorCredentials('provider_account', (string) $account->id);

        return [
            'connected' => $account !== null && (bool) $account->connector_enabled && $hasCreds,
            'connector' => $account?->connector,
            'account_id' => $account?->id,
            'last_tested_at' => $account?->last_tested_at,
            'last_result' => $account?->last_test_result,
        ];
    }

    /** Campos que pide cada conector (para que la UI los muestre). @return array<string, list<string>> */
    public function fields(): array
    {
        $out = [];
        foreach (self::CONNECTORS as $connector) {
            $out[$connector] = ProviderConnectorCatalog::fieldsFor($connector);
        }

        return $out;
    }

    /**
     * Conecta (o reconecta) el proveedor de facturación con las credenciales dadas.
     *
     * @param  array<string, string>  $credentials
     * @return array{connected: bool, connector: string, account_id: string, test: array<string, mixed>}
     */
    public function connect(string $connector, array $credentials): array
    {
        if (! in_array($connector, self::CONNECTORS, true)) {
            throw ProblemException::badRequest('Proveedor de facturación no admitido.');
        }
        $fields = ProviderConnectorCatalog::fieldsFor($connector);
        $missing = array_filter($fields, fn ($f) => trim((string) ($credentials[$f] ?? '')) === '');
        if ($missing !== []) {
            throw ProblemException::validation(['credentials' => ['Faltan datos: '.implode(', ', $missing).'.']]);
        }

        $account = DB::transaction(function () use ($connector, $credentials, $fields): ProviderAccount {
            $provider = $this->provider($connector);
            $account = $this->account() ?? ProviderAccount::create([
                'provider_id' => $provider->id, 'label' => 'Facturación electrónica', 'connector' => $connector,
            ]);
            if ($account->connector !== $connector) {
                $account->forceFill(['connector' => $connector])->save();
            }
            $this->integrations->storeCredentials($account, $connector, array_intersect_key($credentials, array_flip($fields)));

            return $account->refresh();
        });

        $test = $this->integrations->test($account);
        DB::table('provider_accounts')->where('id', $account->id)->update([
            'connector_enabled' => (bool) ($test['ok'] ?? false),
            'last_tested_at' => now(),
            'last_test_result' => json_encode($test, JSON_THROW_ON_ERROR),
            'capabilities' => json_encode($test['capabilities'] ?? [], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);

        $this->audit->record('einvoice.connected', 'provider_account', (string) $account->id, null, null, [
            'connector' => $connector, 'ok' => (bool) ($test['ok'] ?? false),
        ]);

        return ['connected' => (bool) ($test['ok'] ?? false), 'connector' => $connector, 'account_id' => (string) $account->id, 'test' => $test];
    }

    private function account(): ?ProviderAccount
    {
        return ProviderAccount::query()
            ->whereIn('connector', self::CONNECTORS)
            ->orderByDesc('last_tested_at')
            ->first()
            ?? ProviderAccount::query()->whereHas('provider', fn ($q) => $q->where('type', 'einvoice'))->first();
    }

    private function provider(string $connector): Provider
    {
        $provider = Provider::query()->where('code', 'einvoice')->first()
            ?? Provider::query()->where('type', 'einvoice')->first();
        if ($provider !== null) {
            if ($provider->connector !== $connector) {
                $provider->forceFill(['connector' => $connector])->save();
            }

            return $provider;
        }

        return Provider::create([
            'code' => 'einvoice', 'name' => 'Facturación electrónica', 'type' => 'einvoice',
            'connector' => $connector, 'cost_currency' => 'PEN',
        ]);
    }
}
