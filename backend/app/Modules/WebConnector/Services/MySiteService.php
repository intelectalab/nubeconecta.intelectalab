<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Models\SiteTemplateVersion;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * «Mi sitio» (fase 2): el propio inquilino ve y edita el contenido del sitio comercial
 * que se le instaló en el alta. El esquema de campos editables vive en el manifiesto de
 * la versión de la plantilla, que pertenece a la organización OPERADORA; por eso se lee
 * sin el scope de organización (el inquilino solo tiene su instalación, no la plantilla).
 * No toca la máquina de estados del operador (`status`): el contenido tiene su propio
 * ciclo borrador → publicado (`content` → `published_content`).
 */
final class MySiteService
{
    /** Longitudes máximas por tipo de campo. */
    private const MAX_TEXT = 200;

    private const MAX_TEXTAREA = 2000;

    private const MAX_LIST_ITEMS = 20;

    public function __construct(private readonly AuditLogger $audit) {}

    /** La instalación del sitio del inquilino de la sesión (la más reciente de su organización), o null. */
    public function currentInstall(): ?SiteTemplateInstall
    {
        return SiteTemplateInstall::query()
            ->with('brand:id,name,code,domain')
            ->latest('created_at')
            ->first();
    }

    /** Versión de la plantilla (catálogo del operador): se lee sin el scope de organización. */
    public function version(SiteTemplateInstall $install): ?SiteTemplateVersion
    {
        return SiteTemplateVersion::query()
            ->withoutGlobalScope('organization')
            ->with(['template' => fn ($q) => $q->withoutGlobalScope('organization')])
            ->find($install->site_template_version_id);
    }

    /**
     * Esquema de secciones del manifiesto, normalizado a una lista uniforme:
     * [ ['key','titulo','campos'=>[ ['key','label','type','default'] ]] ].
     * Tolera manifiestos antiguos donde `secciones` es una lista de strings (sin campos).
     *
     * @return list<array{key:string,titulo:string,campos:list<array{key:string,label:string,type:string,default:mixed}>}>
     */
    public function schema(?SiteTemplateVersion $version): array
    {
        $secciones = $version?->manifest['secciones'] ?? [];
        if (! is_array($secciones)) {
            return [];
        }

        $out = [];
        foreach ($secciones as $seccion) {
            if (is_string($seccion)) {
                $out[] = ['key' => $seccion, 'titulo' => Str::headline($seccion), 'campos' => []];

                continue;
            }
            if (! is_array($seccion) || ! isset($seccion['key'])) {
                continue;
            }
            $campos = [];
            foreach ((array) ($seccion['campos'] ?? []) as $campo) {
                if (! is_array($campo) || ! isset($campo['key'], $campo['type'])) {
                    continue;
                }
                $campos[] = [
                    'key' => (string) $campo['key'],
                    'label' => (string) ($campo['label'] ?? Str::headline((string) $campo['key'])),
                    'type' => (string) $campo['type'],
                    'default' => $campo['default'] ?? ($campo['type'] === 'lista' ? [] : ''),
                ];
            }
            $out[] = [
                'key' => (string) $seccion['key'],
                'titulo' => (string) ($seccion['titulo'] ?? Str::headline((string) $seccion['key'])),
                'campos' => $campos,
            ];
        }

        return $out;
    }

    /**
     * Valida el contenido recibido contra el esquema y guarda el borrador (`content`).
     * Rechaza (422) secciones o campos desconocidos y tipos/longitudes inválidos.
     *
     * Fusiona POR SECCIÓN: las secciones no enviadas se conservan (así el editor puede
     * guardar sección por sección sin perder el resto); una sección enviada reemplaza
     * por completo sus campos.
     *
     * @param  array<string,mixed>  $content
     */
    public function saveContent(SiteTemplateInstall $install, array $content): SiteTemplateInstall
    {
        $schema = $this->schema($this->version($install));
        $clean = $this->validateAgainstSchema($content, $schema);
        $merged = array_replace($install->content ?: [], $clean);

        $before = ['content' => $install->content];
        $install->forceFill(['content' => $merged])->save();
        $this->audit->record('my_site.content_saved', 'site_template_install', $install->id, $before, ['content' => $merged]);

        return $install->refresh();
    }

    /** Publica el contenido: copia el borrador a la instantánea pública. No cambia `status` (máquina del operador). */
    public function publish(SiteTemplateInstall $install): SiteTemplateInstall
    {
        if (($install->content ?? []) === []) {
            throw ProblemException::validation(['content' => ['No hay contenido que publicar; guarda primero tu sitio.']]);
        }

        return DB::transaction(function () use ($install): SiteTemplateInstall {
            $install->forceFill([
                'published_content' => $install->content,
                'content_published_at' => now(),
            ])->save();
            $this->audit->record('my_site.published', 'site_template_install', $install->id, null, ['at' => now()->toIso8601String()]);

            return $install->refresh();
        });
    }

    /**
     * Combina el contenido guardado con los valores por defecto del esquema, para
     * renderizar: cada campo toma su valor guardado o, si falta, el default. Devuelve
     * una estructura lista para la vista: sección → campo → valor.
     *
     * @param  array<string,mixed>  $content
     * @param  list<array{key:string,titulo:string,campos:list<array{key:string,label:string,type:string,default:mixed}>}>  $schema
     * @return array<string,array<string,mixed>>
     */
    public function withDefaults(array $content, array $schema): array
    {
        $out = [];
        foreach ($schema as $seccion) {
            $saved = is_array($content[$seccion['key']] ?? null) ? $content[$seccion['key']] : [];
            foreach ($seccion['campos'] as $campo) {
                $out[$seccion['key']][$campo['key']] = $saved[$campo['key']] ?? $campo['default'];
            }
        }

        return $out;
    }

    /**
     * Planes vendibles de la marca del inquilino con su precio al público (IGV incluido),
     * para mostrarlos en la sección "Planes" del sitio. Misma fuente que el catálogo
     * público (product_listings/plans/plan_prices), scopeada por la organización y marca
     * de la instalación (consulta explícita; el render resuelve la instalación sin scope).
     * Solo lo marcado como vendible en línea y con precio vigente en PEN.
     *
     * @return list<array{name:string,tagline:?string,price:string,period:string,featured:bool}>
     */
    public function sellablePlans(SiteTemplateInstall $install): array
    {
        $org = (string) $install->organization_id;
        $brand = (string) $install->brand_id;
        $today = now()->toDateString();
        $currency = 'PEN';

        $rate = DB::table('tax_rates')->where('organization_id', $org)->where('code', 'igv')
            ->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))
            ->orderByDesc('effective_from')->value('rate_percent');
        $taxFactor = 1.0 + ((float) ($rate ?? 0)) / 100.0;

        $price = DB::table('plan_prices')->select('price_minor', 'promo_price_minor', 'currency')
            ->whereColumn('plan_id', 'pl.id')->where('currency', $currency)
            ->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))
            ->orderByDesc('effective_from')->limit(1);

        $rows = DB::table('product_listings as l')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->join('plans as pl', 'pl.product_id', '=', 'p.id')
            ->joinLateral($price, 'pr')
            ->where('l.organization_id', $org)
            ->where('l.brand_id', $brand)
            ->whereNull('l.deleted_at')->whereNull('p.deleted_at')->whereNull('pl.deleted_at')
            ->where('p.is_active', true)->where('pl.is_active', true)
            ->where('l.sellable_online', true)->where('p.sellable_online', true)
            ->where(fn ($q) => $q->whereNull('p.brand_id')->orWhere('p.brand_id', $brand))
            ->where(fn ($q) => $q->whereNull('l.visible_from')->orWhere('l.visible_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('l.visible_until')->orWhere('l.visible_until', '>', $today))
            ->orderByDesc('l.is_featured')->orderBy('l.sort_order')->orderBy('pl.code')
            ->limit(12)
            ->get(['pl.name as plan_name', 'pl.cycle', 'l.display_name', 'l.tagline', 'l.is_featured', 'pr.price_minor', 'pr.promo_price_minor', 'pr.currency']);

        $sym = ['PEN' => 'S/', 'USD' => 'US$'];
        $periods = [
            'monthly' => '/mes', 'quarterly' => '/trim.', 'semiannual' => '/sem.',
            'annual' => '/año', 'yearly' => '/año', 'biennial' => '/2 años', 'triennial' => '/3 años',
            'one_time' => '', 'onetime' => '',
        ];

        return $rows->map(function (object $r) use ($taxFactor, $sym, $periods): array {
            $names = json_decode((string) $r->display_name, true);
            $names = is_array($names) ? $names : [];
            $taglines = json_decode((string) $r->tagline, true);
            $taglines = is_array($taglines) ? $taglines : [];
            $base = (int) $r->price_minor;
            $promo = $r->promo_price_minor !== null ? (int) $r->promo_price_minor : null;
            $net = ($promo !== null && $promo > 0 && $promo < $base) ? $promo : $base;
            $gross = (int) round($net * $taxFactor);
            $cur = trim((string) $r->currency);
            $name = $names['es'] ?? (reset($names) ?: null);

            return [
                'name' => (is_string($name) && $name !== '') ? $name : (string) $r->plan_name,
                'tagline' => isset($taglines['es']) && is_string($taglines['es']) ? $taglines['es'] : null,
                'price' => ($sym[$cur] ?? $cur.' ').number_format($gross / 100, 2),
                'period' => $periods[(string) $r->cycle] ?? '',
                'featured' => (bool) $r->is_featured,
            ];
        })->all();
    }

    /**
     * Planes de EJEMPLO para la vista previa cuando el revendedor aún no tiene productos
     * vendibles. Nunca se usan en el sitio publicado (ahí solo van los reales del catálogo):
     * sirven para que, al editar, vea cómo quedará la sección "Planes" y no un hueco.
     *
     * @return list<array{name:string,tagline:?string,price:string,period:string,featured:bool}>
     */
    public function examplePlans(): array
    {
        return [
            ['name' => 'Básico', 'tagline' => 'Para empezar', 'price' => 'S/ 19.90', 'period' => '/mes', 'featured' => false],
            ['name' => 'Profesional', 'tagline' => 'El más elegido', 'price' => 'S/ 39.90', 'period' => '/mes', 'featured' => true],
            ['name' => 'Empresa', 'tagline' => 'Máximo rendimiento', 'price' => 'S/ 79.90', 'period' => '/mes', 'featured' => false],
        ];
    }

    /**
     * Rellena, SOLO para la vista previa, los campos de "Contacto" que el revendedor aún no
     * escribió, con marcadores de ejemplo. No toca campos ya rellenados ni el contenido
     * guardado: es un adorno de preview para que la sección no se vea vacía.
     *
     * @param  array<string,array<string,mixed>>  $data
     * @return array<string,array<string,mixed>>
     */
    public function withPreviewExamples(array $data): array
    {
        $ejemplo = [
            'email' => 'contacto@tumarca.pe',
            'telefono' => '+51 999 999 999',
            'direccion' => 'Av. Ejemplo 123, Lima, Perú',
        ];
        foreach ($ejemplo as $campo => $valor) {
            if (trim((string) ($data['contacto'][$campo] ?? '')) === '') {
                $data['contacto'][$campo] = $valor;
            }
        }

        return $data;
    }

    /**
     * @param  array<string,mixed>  $content
     * @param  list<array{key:string,titulo:string,campos:list<array{key:string,label:string,type:string,default:mixed}>}>  $schema
     * @return array<string,array<string,mixed>>
     */
    private function validateAgainstSchema(array $content, array $schema): array
    {
        /** @var array<string,array<string,string>> $allowed  section => field => type */
        $allowed = [];
        foreach ($schema as $seccion) {
            foreach ($seccion['campos'] as $campo) {
                $allowed[$seccion['key']][$campo['key']] = $campo['type'];
            }
        }

        $errors = [];
        $clean = [];
        foreach ($content as $sectionKey => $fields) {
            if (! isset($allowed[$sectionKey])) {
                $errors["content.{$sectionKey}"] = ['Sección desconocida para esta plantilla.'];

                continue;
            }
            if (! is_array($fields)) {
                $errors["content.{$sectionKey}"] = ['El contenido de la sección debe ser un objeto.'];

                continue;
            }
            foreach ($fields as $fieldKey => $value) {
                $type = $allowed[$sectionKey][$fieldKey] ?? null;
                $path = "content.{$sectionKey}.{$fieldKey}";
                if ($type === null) {
                    $errors[$path] = ['Campo desconocido para esta sección.'];

                    continue;
                }
                [$ok, $result] = $this->validateValue($type, $value);
                if (! $ok) {
                    $errors[$path] = [$result];

                    continue;
                }
                $clean[$sectionKey][$fieldKey] = $result;
            }
        }

        if ($errors !== []) {
            throw ProblemException::validation($errors);
        }

        return $clean;
    }

    /**
     * Valida y sanea un valor según su tipo.
     *
     * @return array{0:bool,1:mixed}  [ok, valor saneado] o [false, mensaje de error]
     */
    private function validateValue(string $type, mixed $value): array
    {
        return match ($type) {
            'text' => is_string($value) && mb_strlen($value) <= self::MAX_TEXT
                ? [true, trim($value)]
                : [false, 'Debe ser texto de hasta '.self::MAX_TEXT.' caracteres.'],
            'textarea' => is_string($value) && mb_strlen($value) <= self::MAX_TEXTAREA
                ? [true, trim($value)]
                : [false, 'Debe ser texto de hasta '.self::MAX_TEXTAREA.' caracteres.'],
            'lista' => $this->validateList($value),
            default => [false, 'Tipo de campo no soportado.'],
        };
    }

    /** @return array{0:bool,1:mixed} */
    private function validateList(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return [false, 'Debe ser una lista.'];
        }
        if (count($value) > self::MAX_LIST_ITEMS) {
            return [false, 'Hasta '.self::MAX_LIST_ITEMS.' elementos.'];
        }
        $out = [];
        foreach ($value as $item) {
            if (! is_string($item) || mb_strlen($item) > self::MAX_TEXT) {
                return [false, 'Cada elemento debe ser texto de hasta '.self::MAX_TEXT.' caracteres.'];
            }
            $item = trim($item);
            if ($item !== '') {
                $out[] = $item;
            }
        }

        return [true, $out];
    }
}
