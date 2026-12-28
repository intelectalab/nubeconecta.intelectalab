<?php

declare(strict_types=1);

namespace App\Modules\Providers\Services;

use App\Modules\Billing\Connectors\MercadoPagoConnector;
use App\Modules\Billing\Connectors\NubefactConnector;
use App\Modules\Billing\Connectors\OwnEInvoiceConnector;
use App\Modules\Billing\Connectors\SunatCredentialConnector;
use App\Modules\Billing\Services\EInvoiceConnectorResolver;
use App\Modules\Domains\Services\RegistrarSyncService;
use App\Modules\Inventory\Connectors\AwsEc2Connector;
use App\Modules\Inventory\Connectors\ContaboConnector;
use App\Modules\Inventory\Connectors\DigitalOceanConnector;
use App\Modules\Inventory\Connectors\S3ObjectStorageConnector;
use App\Modules\Inventory\Connectors\WhmConnector;
use App\Modules\Inventory\Services\ObjectStorageSyncService;
use App\Modules\Inventory\Services\ProviderResourceSyncService;
use App\Modules\Providers\Integrations\ProviderConnectorCatalog;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Http\OutboundUrlGuard;
use App\Shared\Mail\ElasticEmailConnector;
use Illuminate\Support\Facades\DB;

/**
 * Despacha las operaciones de "Servicios externos" al conector que corresponde al
 * tipo de proveedor de la cuenta: registrador (Namecheap/NameSilo, delega en
 * RegistrarSyncService), hosting (WHM/cPanel) o servidores (Contabo). Las
 * credenciales salen SIEMPRE de la Bóveda (lectura de sistema), nunca de .env.
 */
final class ProviderIntegrationManager
{
    /**
     * Conectores cuya sincronización concilia inventario de infraestructura en `resources`
     * (hosting, servidores, buckets). Los registradores (dominios) NO van aquí: tienen su
     * propio job (SyncDomains). Lo usa el sync automático periódico (SyncProviderResources).
     */
    public const RESOURCE_CONNECTORS = ['whm', 'contabo', 'digitalocean', 'aws', 's3'];

    public function __construct(
        private readonly VaultService $vault,
        private readonly RegistrarSyncService $registrarSync,
        private readonly ProviderResourceSyncService $resourceSync,
        private readonly ObjectStorageSyncService $objectStorageSync,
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
            'namecheap', 'namesilo', 'simulated_registrar' => $this->registrarSync->testConnection($account),
            'whm' => $this->whmFor($account)->testConnection(),
            'contabo' => $this->contaboFor($account)->testConnection(),
            'digitalocean' => $this->digitalOceanFor($account)->testConnection(),
            'aws' => $this->awsFor($account)->testConnection(),
            's3' => $this->s3TestConnection($account),
            'mercadopago' => MercadoPagoConnector::withCredentials($this->credentials($account))->testConnection(),
            'elastic_email' => ElasticEmailConnector::withCredentials($this->credentials($account))->testConnection(),
            'nubefact', 'own_einvoice' => $this->testEInvoice($account),
            'sunat' => SunatCredentialConnector::withCredentials($this->credentials($account))->testConnection(),
            default => ['ok' => false, 'error' => 'La cuenta no tiene un conector por API configurado.'],
        };
    }

    /**
     * Sincroniza desde el proveedor (solo lectura): registradores (dominios),
     * hosting (WHM/cPanel → cuentas) y servidores (Contabo → instancias). La
     * conciliación de hosting y servidores la hace Inventory en `resources`,
     * idempotente por id externo; si el conector no soporta el listado, deja una
     * tarea asistida. Al terminar bien, sella `provider_accounts.last_synced_at`.
     *
     * @return array{ok: bool, error?: string}
     */
    public function sync(ProviderAccount $account): array
    {
        $label = (string) $account->label;
        $result = match ((string) $account->connector) {
            'namecheap', 'namesilo', 'simulated_registrar' => $this->registrarSync->sync($account),
            'whm' => $this->resourceSync->syncHosting((string) $account->id, $label, $this->whmFor($account)),
            'contabo' => $this->resourceSync->syncServers((string) $account->id, $label, $this->contaboFor($account)),
            'digitalocean' => $this->resourceSync->syncServers((string) $account->id, $label, $this->digitalOceanFor($account)),
            'aws' => $this->resourceSync->syncServers((string) $account->id, $label, $this->awsFor($account)),
            's3' => $this->objectStorageSync->sync((string) $account->id, $label, $this->s3For($account)),
            default => ['ok' => false, 'error' => 'La sincronización automática aún no está disponible para este tipo de proveedor.'],
        };

        if ($result['ok'] ?? false) {
            DB::table('provider_accounts')->where('id', $account->id)->update(['last_synced_at' => now()]);
        }

        return $result;
    }

    /** @return array{ok: bool, error?: string} */
    private function testEInvoice(ProviderAccount $account): array
    {
        $creds = $this->credentials($account);
        $ruc = preg_replace('/\D/', '', (string) ($creds['ruc'] ?? ''));
        if (strlen($ruc) !== 11) {
            return ['ok' => false, 'error' => 'El RUC debe tener 11 dígitos.'];
        }
        if (! DB::table('legal_entities')->where('organization_id', $account->organization_id)->where('tax_id', $ruc)->exists()) {
            return ['ok' => false, 'error' => 'Ese RUC no está en Datos fiscales y de cobro. Regístrelo primero.'];
        }
        $connector = EInvoiceConnectorResolver::make((string) $account->connector, $creds, app(OutboundUrlGuard::class));

        return $connector instanceof NubefactConnector || $connector instanceof OwnEInvoiceConnector ? $connector->testConnection() : ['ok' => false, 'error' => 'Conector desconocido.'];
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

    private function digitalOceanFor(ProviderAccount $account): DigitalOceanConnector
    {
        $cfg = (array) config('hub.provisioning.vps.digitalocean', []);

        return new DigitalOceanConnector(array_merge([
            'api_url' => $cfg['api_url'] ?? '',
            'verify_tls' => $cfg['verify_tls'] ?? true,
            'timeout' => $cfg['timeout'] ?? 20,
        ], $this->credentials($account)));
    }

    private function awsFor(ProviderAccount $account): AwsEc2Connector
    {
        $cfg = (array) config('hub.provisioning.vps.aws', []);

        return new AwsEc2Connector(array_merge([
            'endpoint' => $cfg['endpoint'] ?? '',
            'verify_tls' => $cfg['verify_tls'] ?? true,
            'timeout' => $cfg['timeout'] ?? 20,
        ], $this->credentials($account)));
    }

    private function s3For(ProviderAccount $account): S3ObjectStorageConnector
    {
        $cfg = (array) config('hub.provisioning.storage.s3', []);

        return new S3ObjectStorageConnector(array_merge([
            'verify_tls' => $cfg['verify_tls'] ?? true,
            'timeout' => $cfg['timeout'] ?? 20,
        ], $this->credentials($account)));
    }

    /** @return array{ok: bool, capabilities?: list<string>, count?: ?int, error?: string} */
    private function s3TestConnection(ProviderAccount $account): array
    {
        $connector = $this->s3For($account);
        $r = $connector->listBuckets();
        if (! ($r['ok'] ?? false)) {
            return ['ok' => false, 'error' => $r['error'] ?? 'No se pudo conectar con el almacenamiento de objetos.'];
        }

        return ['ok' => true, 'capabilities' => $connector->capabilities(), 'count' => count((array) ($r['buckets'] ?? []))];
    }
}
