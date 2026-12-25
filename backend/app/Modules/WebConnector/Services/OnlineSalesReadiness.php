<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\Billing\Services\CardPaymentService;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\DB;

/** Qué le falta a la empresa para cobrar en línea, en el orden en que conviene resolverlo. `screen` es la pantalla del panel. */
final class OnlineSalesReadiness
{
    public function __construct(private readonly CurrentOrganization $organization, private readonly CardPaymentService $cards, private readonly SettingsReader $settings) {}

    /** @return array{ready: bool, items: list<array{key: string, title: string, done: bool, help: string, screen: ?string}>} */
    public function check(): array
    {
        $org = $this->organization->id();
        $today = now()->toDateString();
        $has = static fn (string $table, callable $where): bool => $where(DB::table($table)->where('organization_id', $org))->exists();
        $series = DB::table('document_series')->where('organization_id', $org)->where('is_active', true)->whereIn('document_type', ['invoice', 'receipt'])->distinct()->pluck('document_type')->all();
        $terms = $has('legal_documents', fn ($q) => $q->where('kind', 'terms')->whereNotNull('published_version_id')->whereNull('deleted_at'));
        $item = static fn (string $key, string $title, bool $done, string $help, ?string $screen): array => compact('key', 'title', 'done', 'help', 'screen');

        $items = [
            $item('legal_entity', 'Datos fiscales', $has('legal_entities', fn ($q) => $q->where('tax_id', '<>', 'POR-COMPLETAR')), 'Registre su RUC y razón social.', 'identidad'),
            $item('tax_rate', 'Tasa de IGV', $has('tax_rates', fn ($q) => $q->where('code', 'igv')->where('effective_from', '<=', $today)->where(fn ($w) => $w->whereNull('effective_to')->orWhere('effective_to', '>', $today))), 'La registra el soporte de la plataforma. Revise antes que sus precios estén sin IGV.', null),
            $item('series', 'Series de boleta y factura', count($series) === 2, 'Cree una serie para boletas y otra para facturas. Consúltelas con su contador.', 'identidad'),
            $item('gateway', 'Mercado Pago conectado', $this->cards->enabled(), 'Conecte la cuenta de Mercado Pago de su empresa. El dinero llega ahí.', 'proveedores'),
            $item('products', 'Productos en venta en línea', $has('products', fn ($q) => $q->where('sellable_online', true)->where('is_active', true)->whereNull('deleted_at')), 'Active «Venta en línea» en los planes que quiera vender.', 'catalogo'),
            $item('terms', 'Términos y condiciones publicados', $terms, 'Publique sus condiciones, revisadas por un abogado. El comprador debe aceptarlas.', 'wp'),
            $item('switch', 'Venta desde la web activada', $this->settings->bool('orders.online.enabled', true) && $this->settings->bool('web_connector.embed.checkout_enabled', false), 'Actívela cuando lo demás esté listo.', 'ventas-en-linea'),
        ];

        return ['ready' => ! in_array(false, array_column($items, 'done'), true), 'items' => $items];
    }
}
