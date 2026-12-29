<?php

declare(strict_types=1);

namespace App\Modules\Providers\Services;

use App\Modules\Providers\Models\Provider;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;

/**
 * Conexión guiada de Mercado Pago (historia 554): el inquilino pega su token de acceso
 * y su clave de webhook, y el sistema arma por él la cuenta de proveedor (tipo pago),
 * guarda las credenciales CIFRADAS en la Bóveda, prueba la conexión real contra Mercado
 * Pago y, si pasa, deja la pasarela lista (el paso «cobro» de «Activa tu tienda» se pone
 * en verde). Envuelve el flujo técnico de «Servicios externos» en un solo paso. Las
 * credenciales nunca se devuelven ni se registran.
 */
final class CardGatewayOnboardingService
{
    private const CONNECTOR = 'mercadopago';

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
            'sandbox' => (bool) config('hub.billing.card_gateway.mercadopago.sandbox', true),
            'account_id' => $account?->id,
            'last_tested_at' => $account?->last_tested_at,
            'last_result' => $account?->last_test_result,
        ];
    }

    /**
     * Conecta (o reconecta) la cuenta de Mercado Pago del inquilino con las credenciales dadas.
     *
     * @return array{connected: bool, sandbox: bool, account_id: ?string, test: array<string, mixed>}
     */
    public function connect(string $accessToken, string $webhookSecret): array
    {
        $account = DB::transaction(function () use ($accessToken, $webhookSecret): ProviderAccount {
            $provider = $this->provider();
            $account = $this->account() ?? ProviderAccount::create([
                'provider_id' => $provider->id, 'label' => 'Mercado Pago', 'connector' => self::CONNECTOR,
            ]);
            if ($account->connector !== self::CONNECTOR) {
                $account->forceFill(['connector' => self::CONNECTOR])->save();
            }
            $this->integrations->storeCredentials($account, self::CONNECTOR, [
                'access_token' => $accessToken, 'webhook_secret' => $webhookSecret,
            ]);

            return $account->refresh();
        });

        // Prueba real contra Mercado Pago (GET /users/me); solo se habilita si pasa.
        $test = $this->integrations->test($account);
        DB::table('provider_accounts')->where('id', $account->id)->update([
            'connector_enabled' => (bool) ($test['ok'] ?? false),
            'last_tested_at' => now(),
            'last_test_result' => json_encode($test, JSON_THROW_ON_ERROR),
            'capabilities' => json_encode($test['capabilities'] ?? [], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);

        // Auditoría sin credenciales: solo el resultado.
        $this->audit->record('card_gateway.connected', 'provider_account', (string) $account->id, null, null, [
            'connector' => self::CONNECTOR, 'ok' => (bool) ($test['ok'] ?? false), 'sandbox' => (bool) config('hub.billing.card_gateway.mercadopago.sandbox', true),
        ]);

        return [
            'connected' => (bool) ($test['ok'] ?? false),
            'sandbox' => (bool) config('hub.billing.card_gateway.mercadopago.sandbox', true),
            'account_id' => (string) $account->id,
            'test' => $test,
        ];
    }

    /** Cuenta de Mercado Pago del inquilino (en la organización en contexto), si existe. */
    private function account(): ?ProviderAccount
    {
        return ProviderAccount::query()
            ->where('connector', self::CONNECTOR)
            ->orderByDesc('last_tested_at')
            ->first()
            ?? ProviderAccount::query()->whereHas('provider', fn ($q) => $q->where('type', 'payment')->where('connector', self::CONNECTOR))->first();
    }

    /** Proveedor de pago con conector Mercado Pago; lo crea si falta. */
    private function provider(): Provider
    {
        return Provider::query()->where('code', self::CONNECTOR)->first()
            ?? Provider::query()->where('type', 'payment')->where('connector', self::CONNECTOR)->first()
            ?? Provider::create([
                'code' => self::CONNECTOR, 'name' => 'Mercado Pago', 'type' => 'payment',
                'connector' => self::CONNECTOR, 'cost_currency' => 'PEN',
            ]);
    }
}
