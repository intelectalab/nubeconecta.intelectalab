<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Connectors\MercadoPagoConnector;
use App\Modules\Billing\Contracts\CardGatewayConnector;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Organization\Platform;
use Illuminate\Support\Facades\DB;

/**
 * Pasarela de tarjetas POR ORGANIZACIÓN (D-46). El checkout de un inquilino cobra a
 * SU cuenta de Mercado Pago (credenciales de su Bóveda), no a la de la operadora; la
 * operadora cobra con la suya (o el .env). Un inquilino SIN su propia cuenta queda sin
 * pasarela (conector no configurado): nunca se cobra por la cuenta de otra organización.
 *
 * El id de la cuenta se incrusta en el notification_url (MercadoPagoConnector) para que
 * el webhook público resuelva de vuelta a la cuenta correcta y verifique la firma con SU
 * clave de webhook (ver MercadoPagoWebhookController).
 */
final class CardGatewayResolver
{
    public function __construct(private readonly VaultService $vault) {}

    /** Conector de la organización dada (null = la operadora / contexto por defecto). */
    public function forOrganization(?string $organizationId): CardGatewayConnector
    {
        return Platform::crossOrg(function () use ($organizationId): CardGatewayConnector {
            $operatorId = DB::table('organizations')->where('is_operator', true)->value('id');
            $targetOrg = $organizationId ?? $operatorId;
            if ($targetOrg === null) {
                // Sin operadora definida (p. ej. pruebas con el driver de config): usa el .env.
                return MercadoPagoConnector::fromConfig();
            }

            $account = ProviderAccount::withoutGlobalScope('organization')
                ->where('organization_id', $targetOrg)
                ->where('connector', 'mercadopago')
                ->where('connector_enabled', true)
                ->orderByDesc('last_tested_at')
                ->first();
            if ($account !== null) {
                $creds = $this->vault->connectorCredentials('provider_account', (string) $account->id);
                if (is_array($creds) && ! empty($creds['access_token'])) {
                    return MercadoPagoConnector::withCredentials($creds + ['account_id' => (string) $account->id]);
                }
            }

            // La operadora cae al .env (compatibilidad con el cobro ya en vivo); un inquilino
            // sin su propia cuenta queda sin pasarela (no se cobra por la cuenta del operador).
            return (string) $targetOrg === (string) $operatorId
                ? MercadoPagoConnector::fromConfig()
                : MercadoPagoConnector::unconfigured();
        });
    }

    /** Organización dueña de una cuenta de Mercado Pago (para el webhook); null si no existe o no está activa. */
    public function accountOrganization(string $accountId): ?string
    {
        $org = Platform::crossOrg(fn () => ProviderAccount::withoutGlobalScope('organization')
            ->where('id', $accountId)
            ->where('connector', 'mercadopago')
            ->where('connector_enabled', true)
            ->value('organization_id'));

        return $org === null ? null : (string) $org;
    }
}
