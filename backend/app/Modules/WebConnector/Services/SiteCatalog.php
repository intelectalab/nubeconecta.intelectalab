<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\WebConnector\Models\SiteTemplateInstall;
use Illuminate\Support\Facades\DB;

/**
 * Lo que el sitio de una empresa muestra y vende: planes por categoría, extensiones y documentos legales.
 * Consulta con la organización y la marca de la instalación (el sitio público se sirve sin sesión).
 * Nunca devuelve costos, proveedor ni productos que no estén a la venta en línea.
 */
final class SiteCatalog
{
    private const PERIOD = ['monthly' => ['mes', 'Mensual'], 'quarterly' => ['trimestre', 'Trimestral'], 'semiannual' => ['semestre', 'Semestral'], 'annual' => ['año', 'Anual'], 'biennial' => ['2 años', 'Cada 2 años'], 'triennial' => ['3 años', 'Cada 3 años'], 'one_time' => ['', 'Pago único']];

    private const LEGAL = ['terminos-y-condiciones' => 'terms', 'politica-de-privacidad' => 'privacy', 'reembolsos' => 'refunds'];

    /**
     * @return list<array{code: string, name: string, cycles: array<string, string>, plans: list<array<string, mixed>>}>
     */
    public function categories(SiteTemplateInstall $install, string $currency = 'PEN'): array
    {
        [$org, $brand, $today] = [(string) $install->organization_id, (string) $install->brand_id, now()->toDateString()];
        $tax = 1 + ((float) (DB::table('tax_rates')->where('organization_id', $org)->where('code', 'igv')->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))->orderByDesc('effective_from')->value('rate_percent') ?? 0)) / 100;
        $price = DB::table('plan_prices')->select('price_minor', 'promo_price_minor')->whereColumn('plan_id', 'pl.id')->where('currency', $currency)->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))->orderByDesc('effective_from')->limit(1);
        $rows = DB::table('product_listings as l')->join('products as p', 'p.id', '=', 'l.product_id')->join('plans as pl', 'pl.product_id', '=', 'p.id')
            ->join('product_categories as c', 'c.id', '=', 'p.category_id')->joinLateral($price, 'pr')
            ->where('l.organization_id', $org)->where('l.brand_id', $brand)->whereNull('l.deleted_at')->whereNull('p.deleted_at')->whereNull('pl.deleted_at')
            ->where('p.is_active', true)->where('pl.is_active', true)->where('l.sellable_online', true)->where('p.sellable_online', true)
            ->where(fn ($q) => $q->whereNull('p.brand_id')->orWhere('p.brand_id', $brand))
            ->where(fn ($q) => $q->whereNull('l.visible_from')->orWhere('l.visible_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('l.visible_until')->orWhere('l.visible_until', '>', $today))
            ->where('c.kind', '<>', 'domain')->where('pr.price_minor', '>', 0)
            ->orderBy('c.sort_order')->orderBy('c.name')->orderBy('l.sort_order')->orderBy('pr.price_minor')->limit(300)
            ->get(['c.code as category', 'c.name as category_name', 'pl.code', 'pl.name as plan_name', 'pl.cycle', 'l.display_name', 'l.tagline', 'l.highlights', 'l.is_featured', 'pr.price_minor', 'pr.promo_price_minor']);

        $out = [];
        foreach ($rows as $r) {
            $base = (int) $r->price_minor;
            $promo = $r->promo_price_minor === null ? null : (int) $r->promo_price_minor;
            $hasPromo = $promo !== null && $promo > 0 && $promo < $base;
            [$period, $label] = self::PERIOD[$r->cycle] ?? ['', ucfirst((string) $r->cycle)];
            $out[$r->category] ??= ['code' => (string) $r->category, 'name' => (string) $r->category_name, 'cycles' => [], 'plans' => []];
            $out[$r->category]['cycles'][$r->cycle] = $label;
            $out[$r->category]['plans'][] = [
                'code' => (string) $r->code, 'cycle' => (string) $r->cycle, 'name' => $this->text($r->display_name) ?? (string) $r->plan_name, 'tagline' => $this->text($r->tagline),
                'highlights' => array_values(array_filter(array_map(fn ($h) => is_array($h) ? ($h['es'] ?? null) : (is_string($h) ? $h : null), json_decode((string) $r->highlights, true) ?: []))),
                'featured' => (bool) $r->is_featured, 'price' => $this->money((int) round(($hasPromo ? $promo : $base) * $tax), $currency), 'period' => $period,
                'renewal' => $hasPromo ? $this->money((int) round($base * $tax), $currency) : null, 'tax_included' => $tax > 1,
            ];
        }

        return array_values($out);
    }

    /** Extensiones que la marca vende, con el precio del primer año con IGV aparte (igual que el buscador). @return list<string> */
    public function extensions(SiteTemplateInstall $install): array
    {
        return DB::table('domain_extensions')->where('organization_id', $install->organization_id)->where('is_active', true)->where('sellable_online', true)->orderBy('sort_order')->limit(12)->pluck('tld')->map(fn ($t): string => (string) $t)->all();
    }

    /** Documento legal vigente de la marca por la dirección de su página. */
    public function legal(SiteTemplateInstall $install, string $page): ?object
    {
        $kind = self::LEGAL[$page] ?? null;

        return $kind === null ? null : DB::table('legal_documents as d')->join('legal_document_versions as v', fn ($j) => $j->on('v.id', '=', 'd.published_version_id')->where('v.status', 'published'))
            ->where('d.organization_id', $install->organization_id)->where('d.brand_id', $install->brand_id)->where('d.kind', $kind)->whereNull('d.product_category_id')->whereNull('d.deleted_at')
            ->orderByRaw("d.locale = 'es' desc")->first(['d.title', 'v.version_label', 'v.effective_at', 'v.body']);
    }

    /** Páginas legales publicadas, para el pie. @return array<string, string> dirección => título */
    public function legalPages(SiteTemplateInstall $install): array
    {
        $titles = DB::table('legal_documents')->where('organization_id', $install->organization_id)->where('brand_id', $install->brand_id)->whereNotNull('published_version_id')->whereNull('product_category_id')->whereNull('deleted_at')->pluck('title', 'kind');

        return array_filter(array_map(fn (string $kind): ?string => $titles[$kind] ?? null, self::LEGAL));
    }

    private function text(mixed $json): ?string
    {
        $v = json_decode((string) $json, true);
        $v = is_array($v) ? ($v['es'] ?? (reset($v) ?: null)) : null;

        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }

    private function money(int $minor, string $currency): string
    {
        return ($currency === 'USD' ? 'US$ ' : 'S/ ').number_format($minor / 100, 2);
    }
}
