<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\Billing\Services\CardPaymentService;
use App\Modules\Billing\Services\EInvoiceConnectorResolver;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\DB;

/**
 * Qué le falta a la empresa para vender, en el orden en que conviene resolverlo. `screen` es
 * la pantalla del panel. Los pasos dependen de CÓMO vende (ajuste `onboarding.sales_mode`):
 * en modo «panel» su equipo registra cada venta y emite el comprobante desde el panel, así que
 * solo necesita identidad, IGV, series y facturación electrónica; en modo «online» el cliente
 * compra solo desde la web, por lo que además hacen falta pasarela, productos publicados,
 * términos e interruptor de venta web. El modo cambia qué se le PIDE al inquilino, no lo que el
 * backend permite: encender el checkout web o emitir un comprobante conservan sus propios guardas.
 */
final class OnlineSalesReadiness
{
    private const MODES = ['panel', 'online'];

    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly CardPaymentService $cards,
        private readonly SettingsReader $settings,
        private readonly EInvoiceConnectorResolver $einvoice,
    ) {}

    /**
     * @param ?string $mode fuerza el modo a evaluar ('panel'|'online'); si es nulo se toma el declarado por la organización.
     *
     * @return array{ready: bool, mode: string, items: list<array{key: string, title: string, done: bool, help: string, screen: ?string}>}
     */
    public function check(?string $mode = null): array
    {
        $org = $this->organization->id();
        $today = now()->toDateString();
        $has = static fn (string $table, callable $where): bool => $where(DB::table($table)->where('organization_id', $org))->exists();
        $series = DB::table('document_series')->where('organization_id', $org)->where('is_active', true)->whereIn('document_type', ['invoice', 'receipt'])->distinct()->pluck('document_type')->all();
        $terms = $has('legal_documents', fn ($q) => $q->where('kind', 'terms')->whereNotNull('published_version_id')->whereNull('deleted_at'));
        $mode = in_array($mode, self::MODES, true) ? $mode : ($this->settings->get('onboarding.sales_mode', 'panel') === 'online' ? 'online' : 'panel');

        if (getenv('STORE_DIAG')) {
            $r = app(\App\Modules\Billing\Services\CardGatewayResolver::class);
            fwrite(STDERR, '[RDN-DIAG] mode='.$mode.' org='.$org.' cards#'.spl_object_id($this->cards)
                .' enabled='.var_export($this->cards->enabled(), true)
                .' method='.var_export($this->cards->method()?->id, true)
                .' isCfg='.var_export($r->forOrganization((string) $org)->isConfigured(), true)
                .' driver='.var_export(config('hub.billing.card_gateway.driver'), true)
                .' provSetting='.var_export($this->settings->get('billing.card_gateway.provider'), true)."\n");
        }

        /** @var callable(string, string, bool, string, ?string, list<string>): array{key: string, title: string, done: bool, help: string, screen: ?string, modes: list<string>} $item */
        $item = static fn (string $key, string $title, bool $done, string $help, ?string $screen, array $modes): array => compact('key', 'title', 'done', 'help', 'screen', 'modes');

        $all = [
            $item('legal_entity', 'Datos fiscales', $has('legal_entities', fn ($q) => $q->where('tax_id', '<>', 'POR-COMPLETAR')), 'Registre su RUC y razón social.', 'identidad', ['panel', 'online']),
            $item('tax_rate', 'Tasa de IGV', $has('tax_rates', fn ($q) => $q->where('code', 'igv')->where('effective_from', '<=', $today)->where(fn ($w) => $w->whereNull('effective_to')->orWhere('effective_to', '>', $today))), 'La registra el soporte de la plataforma. Revise antes que sus precios estén sin IGV.', null, ['panel', 'online']),
            $item('series', 'Series de boleta y factura', count($series) === 2, 'Cree una serie para boletas y otra para facturas. Consúltelas con su contador.', 'identidad', ['panel', 'online']),
            $item('einvoice', 'Facturación electrónica conectada', $this->einvoice->configured(), 'Conecte su proveedor de facturación electrónica (Nubefact o propio). Sin él no puede emitir boletas ni facturas válidas ante SUNAT.', 'proveedores', ['panel', 'online']),
            $item('gateway', 'Mercado Pago conectado', $this->cards->enabled(), 'Conecte la cuenta de Mercado Pago de su empresa. El dinero llega ahí.', 'proveedores', ['online']),
            $item('products', 'Productos en venta en línea', $has('products', fn ($q) => $q->where('sellable_online', true)->where('is_active', true)->whereNull('deleted_at')), 'Active «Venta en línea» en los planes que quiera vender.', 'catalogo', ['online']),
            $item('terms', 'Términos y condiciones publicados', $terms, 'Publique sus condiciones, revisadas por un abogado. El comprador debe aceptarlas.', 'wp', ['online']),
            $item('switch', 'Venta desde la web activada', $this->settings->bool('orders.online.enabled', true) && $this->settings->bool('web_connector.embed.checkout_enabled', false), 'Actívela cuando lo demás esté listo.', 'ventas-en-linea', ['online']),
        ];

        $items = array_values(array_map(
            static fn (array $i): array => ['key' => $i['key'], 'title' => $i['title'], 'done' => $i['done'], 'help' => $i['help'], 'screen' => $i['screen']],
            array_filter($all, static fn (array $i): bool => in_array($mode, $i['modes'], true)),
        ));

        return ['ready' => ! in_array(false, array_column($items, 'done'), true), 'mode' => $mode, 'items' => $items];
    }
}
