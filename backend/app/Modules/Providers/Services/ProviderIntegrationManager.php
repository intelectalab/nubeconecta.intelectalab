<?php

declare(strict_types=1);

namespace App\Modules\Providers\Services;

use App\Modules\Billing\Connectors\MercadoPagoConnector;
use App\Modules\Billing\Connectors\SunatCredentialConnector;
use App\Modules\Domains\Services\RegistrarSyncService;
use App\Modules\Inventory\Connectors\ContaboConnector;
use App\Modules\Inventory\Connectors\WhmConnector;
use App\Modules\Providers\Integrations\ProviderConnectorCatalog;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Mail\ElasticEmailConnector;

/**
 * Despacha las operaciones de "Servicios externos" al conector que corresponde al
 * tipo de proveedor de la cuenta: registrador (Namecheap/NameSilo, delega en
 * RegistrarSyncService), hosting (WHM/cPanel) o servidores (Contabo). Las
 * credenciales salen SIEMPRE de la Bóveda (lectura de sistema), nunca de .env.
 */
final class ProviderIntegrationManager
{
    public function __construct(
        private readonly VaultService $vault,
        private readonly RegistrarSyncService $registrarSync,
    ) {}

    /** Guarda las credenciales del conector en la Bóveda con la `kind` del catálogo. */
    public function storeCredentials(ProviderAccount $account, string $connector, array $credentials): void
    {
        $fields = ProviderConnectorCatalog::fieldsFor($connector);
        $creds = array_intersect_key($credentials, array_flip($fields));

        $this->vault->storeConnectorCredentials(
            'provider_account',
            (string) $account->id,
            ProviderConnectorCatalog::kindFor($connector),
            trim("{$account->label} · {$connector}"),
            $creds,
            $creds['api_user'] ?? $creds['username'] ?? null,
        );
    }

    /**
     * Prueba la conexión real (solo lectura) con el conector de la cuenta.
     *
     * @return array{ok: bool, capabilities?: list<string>, count?: ?int, version?: ?string, error?: string}
     */
    public function test(ProviderAccount $account): array
    {
        return match ((string) $account->connector) {
            'namecheap', 'namesilo' => $this->registrarSync->testConnection($account),
            'whm' => $this->whmFor($account)->testConnection(),
            'contabo' => $this->contaboFor($account)->testConnection(),
            'mercadopago' => MercadoPagoConnector::withCredentials($this->credentials($account))->testConnection(),
            'elastic_email' => ElasticEmailConnector::withCredentials($this->credentials($account))->testConnection(),
            'sunat' => SunatCredentialConnector::withCredentials($this->credentials($account))->testConnection(),
            default => ['ok' => false, 'error' => 'La cuenta no tiene un conector por API configurado.'],
        };
    }

    /**
     * Sincroniza desde el proveedor (solo lectura). Hoy solo los registradores
     * sincronizan (dominios); hosting y servidores aún no.
     *
     * @return array{ok: bool, domains?: int, updated?: int, failed?: int, error?: string}
     */
    public function sync(ProviderAccount $account): array
    {
        return match ((string) $account->connector) {
            'namecheap', 'namesilo' => $this->registrarSync->sync($account),
            default => ['ok' => false, 'error' => 'La sincronización automática aún no está disponible para este tipo de proveedor.'],
        };
    }

    private function credentials(ProviderAccount $account): array
    {
        return $this->vault->connectorCredentials('provider_account', (string) $account->id) ?? [];
    }

    private function whmFor(ProviderAccount $account): WhmConnector
    {
        $cfg = (array) config('hub.provisioning.hosting.whm', []);

        return new WhmConnector(array_merge(
            ['verify_tls' => $cfg['verify_tls'] ?? true, 'timeout' => $cfg['timeout'] ?? 20],
            $this->credentials($account),
        ));
    }

    private function contaboFor(ProviderAccount $account): ContaboConnector
    {
        $cfg = (array) config('hub.provisioning.vps.contabo', []);

        return new ContaboConnector(array_merge([
            'token_url' => $cfg['token_url'] ?? '',
            'api_url' => $cfg['api_url'] ?? '',
            'verify_tls' => $cfg['verify_tls'] ?? true,
            'timeout' => $cfg['timeout'] ?? 20,
        ], $this->credentials($account)));
    }
}
