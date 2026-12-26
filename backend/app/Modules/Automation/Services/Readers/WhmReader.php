<?php

declare(strict_types=1);

namespace App\Modules\Automation\Services\Readers;

use App\Modules\Automation\Contracts\ExternalSourceReader;
use App\Modules\Automation\Models\ExternalMigration;
use App\Modules\Inventory\Connectors\WhmConnector;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Shared\Http\Problem\ProblemException;

/**
 * Lee un WHM/cPanel por API (WHM API 1 `listaccts`) como origen de migración
 * (importador §28, `source_system = whm`, `source_kind = api`). Usa las credenciales
 * de SOLO LECTURA de la Bóveda de la propia organización (nunca las del operador): la
 * pasarela la entrega `OrgConnectorGateways::whmForOrg`, que las construye desde la
 * cuenta de conector de la organización. Cada cuenta cPanel se normaliza en tres
 * entidades del destino: el cliente (`customers`), su servicio de hosting (`services`)
 * y su dominio principal (`domains`). Agnóstico del destino: solo lee y normaliza; la
 * creación real la hace el `MigrationTarget` de cada módulo.
 */
final class WhmReader implements ExternalSourceReader
{
    /** @var array<string, list<array<string, mixed>>> cuentas por id de migración (una sola llamada a WHM) */
    private array $cache = [];

    public function __construct(private readonly OrgConnectorGateways $gateways) {}

    public function supports(ExternalMigration $migration): bool
    {
        return $migration->source_system === 'whm' && $migration->source_kind === 'api';
    }

    public function analyze(ExternalMigration $migration): array
    {
        $accounts = $this->accounts($migration);
        $counts = [];
        foreach ((array) $migration->entities as $entity) {
            $counts[(string) $entity] = iterator_count($this->records($migration, (string) $entity));
        }

        // Mapeo propuesto: campos de WHM detectados y a qué columna de destino van.
        $sample = $accounts[0] ?? [];

        return [
            'counts' => $counts,
            'mapping' => [
                'source_fields' => array_keys($sample),
                'customers' => ['name' => 'email|user', 'email' => 'email', 'external_ref' => 'user'],
                'services' => ['product' => '(fijo) Hosting cPanel', 'plan' => 'plan', 'status' => 'suspended', 'username' => 'user', 'domain' => 'domain'],
                'domains' => ['domain' => 'domain', 'customer_ref' => 'user', 'service_ref' => 'user'],
            ],
        ];
    }

    public function records(ExternalMigration $migration, string $entity): iterable
    {
        foreach ($this->accounts($migration) as $acct) {
            $row = $this->normalize($entity, $acct);
            if ($row !== null) {
                yield $row;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $acct  cuenta tal como la entrega WHM (`data.acct[]`)
     * @return array{external_id: string, data: array<string, mixed>, sha256: string}|null
     */
    private function normalize(string $entity, array $acct): ?array
    {
        $user = trim((string) ($acct['user'] ?? ''));
        $domain = trim((string) ($acct['domain'] ?? ''));
        $email = trim((string) ($acct['email'] ?? ''));
        $suspended = filter_var($acct['suspended'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($user === '') {
            return null; // cuenta sin usuario: no se puede migrar ni correlacionar
        }

        $data = match ($entity) {
            'customers' => [
                'name' => $email !== '' ? $email : $user,
                'email' => $email ?: null,
                'external_ref' => $user,
                'source_system' => 'whm',
            ],
            'services' => [
                'customer_ref' => $user,
                'product' => 'Hosting cPanel',
                'plan' => (string) ($acct['plan'] ?? ''),
                'kind' => 'shared_hosting',
                'username' => $user,
                'domain' => $domain ?: null,
                'status' => $suspended ? 'suspended' : 'active',
                'ip' => $acct['ip'] ?? null,
                'started_at' => $acct['startdate'] ?? null,
                'disk_used' => $acct['diskused'] ?? null,
                'disk_limit' => $acct['disklimit'] ?? null,
            ],
            'domains' => $domain === '' ? null : [
                'domain' => $domain,
                'customer_ref' => $user,
                'service_ref' => $user,
            ],
            default => null,
        };

        if ($data === null) {
            return null;
        }

        $externalId = match ($entity) {
            'domains' => $domain,
            default => $user,
        };

        return [
            'external_id' => $externalId,
            'data' => $data,
            'sha256' => hash('sha256', (string) json_encode($data)),
        ];
    }

    /**
     * Cuentas del WHM de la organización, en una sola llamada por migración. Si la
     * organización no tiene un conector WHM configurado en su Bóveda, es un error de
     * configuración (no una lista vacía): el job marca la migración como fallida con
     * un motivo claro, y el operador carga las credenciales antes de reintentar.
     *
     * @return list<array<string, mixed>>
     */
    private function accounts(ExternalMigration $migration): array
    {
        $key = (string) $migration->id;
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $gateway = $this->gateways->whmForOrg((string) $migration->organization_id);
        if (! $gateway instanceof WhmConnector) {
            throw new ProblemException(
                422,
                'whm_not_configured',
                'La organización no tiene un conector WHM con credenciales en su Bóveda. Cárgalas antes de migrar.'
            );
        }

        return $this->cache[$key] = $gateway->listAccounts();
    }
}
