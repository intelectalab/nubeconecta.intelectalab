<?php

declare(strict_types=1);

namespace App\Modules\Providers\Integrations;

use App\Modules\Domains\Connectors\RegistrarConnectorFactory;
use App\Modules\Domains\Connectors\SimulatedRegistrarConnector;

/**
 * Catálogo de los conectores por API que la pantalla "Servicios externos"
 * ofrece, agrupados por tipo de proveedor (`providers.type`). Cada conector
 * declara el tipo al que aplica, la `kind` con que su credencial se guarda en la
 * Bóveda (`secrets.kind`) y las llaves de credencial que pide. Es la ÚNICA fuente
 * para el controlador: qué conectores se admiten y qué campos pedir.
 *
 * Las llaves de los registradores se toman de RegistrarConnectorFactory para no
 * duplicarlas; aquí solo se añaden los conectores de hosting (WHM/cPanel) y de
 * servidores (Contabo).
 */
final class ProviderConnectorCatalog
{
    /**
     * connector => ['types' => list<string>, 'kind' => string, 'fields' => list<string>]
     *
     * @return array<string, array{types: list<string>, kind: string, fields: list<string>}>
     */
    public static function connectors(): array
    {
        $registrars = [];
        foreach (RegistrarConnectorFactory::CREDENTIAL_FIELDS as $connector => $fields) {
            $registrars[$connector] = ['types' => ['registrar'], 'kind' => 'registrar', 'fields' => $fields];
        }

        if (RegistrarConnectorFactory::simulationAllowed()) {
            $registrars[SimulatedRegistrarConnector::PROVIDER] = ['types' => ['registrar'], 'kind' => 'registrar', 'fields' => []];
        }

        return $registrars + [
            'whm' => ['types' => ['hosting'], 'kind' => 'whm', 'fields' => ['host', 'username', 'token']],
            'contabo' => ['types' => ['cloud', 'server'], 'kind' => 'cloud', 'fields' => ['client_id', 'client_secret', 'api_user', 'api_password']],
            'digitalocean' => ['types' => ['cloud', 'server'], 'kind' => 'cloud', 'fields' => ['token']],
            'aws' => ['types' => ['cloud', 'server'], 'kind' => 'cloud', 'fields' => ['access_key_id', 'secret_access_key', 'region']],
            // Almacenamiento de objetos S3-compatible (AWS S3, Backblaze B2, Wasabi): el endpoint lo da el usuario por cuenta.
            's3' => ['types' => ['cloud'], 'kind' => 'cloud', 'fields' => ['access_key_id', 'secret_access_key', 'region', 'endpoint']],
            'mercadopago' => ['types' => ['payment'], 'kind' => 'api_token', 'fields' => ['access_token', 'webhook_secret']],
            'elastic_email' => ['types' => ['email', 'bulk_email'], 'kind' => 'api_token', 'fields' => ['username', 'password']],
            'nubefact' => ['types' => ['einvoice'], 'kind' => 'api_token', 'fields' => ['ruc', 'route_url', 'token']],
            'own_einvoice' => ['types' => ['einvoice'], 'kind' => 'api_token', 'fields' => ['ruc', 'base_url', 'api_key', 'webhook_secret']],
            'sunat' => ['types' => ['einvoice'], 'kind' => 'app_admin', 'fields' => ['ruc', 'sol_user', 'sol_password']],
        ];
    }

    /** Todos los conectores conocidos (para validar `connector`). @return list<string> */
    public static function all(): array
    {
        return array_keys(self::connectors());
    }

    /**
     * Conectores admitidos para un tipo de proveedor, con sus campos: lo que
     * consume la pantalla para armar el selector y los campos de credencial.
     *
     * @return array<string, list<string>> connector => fields
     */
    public static function supportedForType(string $type): array
    {
        $out = [];
        foreach (self::connectors() as $connector => $meta) {
            if (in_array($type, $meta['types'], true)) {
                $out[$connector] = $meta['fields'];
            }
        }

        return $out;
    }

    /** Llaves de credencial de un conector (vacío si no existe). @return list<string> */
    public static function fieldsFor(string $connector): array
    {
        return self::connectors()[strtolower(trim($connector))]['fields'] ?? [];
    }

    /** `secrets.kind` con que se guarda la credencial del conector. */
    public static function kindFor(string $connector): string
    {
        return self::connectors()[strtolower(trim($connector))]['kind'] ?? 'api_token';
    }

    /** True si el conector aplica al tipo de proveedor dado. */
    public static function allows(string $connector, string $type): bool
    {
        $meta = self::connectors()[strtolower(trim($connector))] ?? null;

        return $meta !== null && in_array($type, $meta['types'], true);
    }
}
