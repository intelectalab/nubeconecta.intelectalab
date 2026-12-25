<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Connectors\FakeEInvoiceConnector;
use App\Modules\Billing\Connectors\NubefactConnector;
use App\Modules\Billing\Connectors\OwnEInvoiceConnector;
use App\Modules\Billing\Connectors\UnconfiguredEInvoiceConnector;
use App\Modules\Billing\Contracts\EInvoiceConnector;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Http\OutboundUrlGuard;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;

/**
 * Proveedor de facturación electrónica POR EMPRESA EMISORA. Cada cuenta de Servicios
 * externos guarda su RUC junto a la clave: solo emite el comprobante cuyo emisor tiene
 * ese mismo RUC. Nunca se usa la cuenta de otra organización ni la de otro RUC.
 *
 * Si hay dos proveedores activos para el mismo RUC manda `billing.einvoice.provider`;
 * sin ese ajuste no se adivina: queda en error y se avisa.
 */
final class EInvoiceConnectorResolver
{
    public const CONNECTORS = [NubefactConnector::NAME, OwnEInvoiceConnector::NAME];

    public function __construct(
        private readonly VaultService $vault,
        private readonly OutboundUrlGuard $guard,
        private readonly SettingsReader $settings,
        private readonly CurrentOrganization $organization,
    ) {}

    /** @param ?string $sticky proveedor que ya recibió este comprobante: no se cambia a mitad de camino */
    public function forIssuer(?string $taxId, ?string $sticky = null): EInvoiceConnector
    {
        $taxId = preg_replace('/\D/', '', (string) $taxId);
        $candidates = [];
        foreach ($this->accounts() as $account) {
            $creds = $this->vault->connectorCredentials('provider_account', (string) $account->id);
            if (is_array($creds) && $taxId !== '' && preg_replace('/\D/', '', (string) ($creds['ruc'] ?? '')) === $taxId) {
                $candidates[] = [(string) $account->connector, $creds];
            }
        }
        if ($candidates === []) {
            return $this->fallback();
        }
        $wanted = in_array($sticky, self::CONNECTORS, true) ? $sticky : (count($candidates) > 1 ? $this->settings->get('billing.einvoice.provider') : null);
        if ($wanted !== null) {
            $candidates = array_values(array_filter($candidates, fn (array $c): bool => $c[0] === $wanted));
            if ($candidates === []) {
                return new UnconfiguredEInvoiceConnector((string) $wanted, 'El proveedor que recibió este comprobante ya no está conectado. Vuelva a conectarlo para consultar su estado.');
            }
        }
        if (count($candidates) > 1) {
            return new UnconfiguredEInvoiceConnector('einvoice', 'Hay más de un proveedor activo para el mismo RUC. Desactive uno o elija el principal en Configuración.');
        }

        return self::make($candidates[0][0], $candidates[0][1], $this->guard);
    }

    /** ¿La organización en contexto tiene algún proveedor real activo? */
    public function configured(): bool
    {
        return $this->accounts()->isNotEmpty();
    }

    /** @param array<string, mixed> $creds */
    public static function make(string $connector, #[\SensitiveParameter] array $creds, OutboundUrlGuard $guard): EInvoiceConnector
    {
        $timeout = (int) config('hub.billing.einvoice.timeout_seconds', 30);

        return match ($connector) {
            NubefactConnector::NAME => new NubefactConnector((string) ($creds['route_url'] ?? ''), (string) ($creds['token'] ?? ''), $guard, $timeout),
            OwnEInvoiceConnector::NAME => new OwnEInvoiceConnector((string) ($creds['base_url'] ?? ''), (string) ($creds['api_key'] ?? ''), preg_replace('/\D/', '', (string) ($creds['ruc'] ?? '')), $guard, $timeout),
            default => new UnconfiguredEInvoiceConnector($connector),
        };
    }

    /** @return \Illuminate\Support\Collection<int, ProviderAccount> */
    private function accounts(): \Illuminate\Support\Collection
    {
        $org = $this->organization->idOrNull();

        return $org === null ? collect() : ProviderAccount::query()->where('organization_id', $org)->whereIn('connector', self::CONNECTORS)
            ->where('connector_enabled', true)->where('status', 'active')->orderBy('id')->get();
    }

    private function fallback(): EInvoiceConnector
    {
        $driver = (string) config('hub.billing.einvoice.driver', 'fake');

        return $driver === 'fake' && ! app()->isProduction() ? new FakeEInvoiceConnector : new UnconfiguredEInvoiceConnector('einvoice');
    }
}
