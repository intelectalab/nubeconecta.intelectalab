<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\Brands\Models\Brand;
use App\Modules\Files\Contracts\PublicImageStore;
use App\Modules\Identity\Models\Organization;
use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Models\SiteTemplateVersion;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\UploadedFile;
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
    /** Dueño de las imágenes del sitio en `files.attachable_type`. */
    public const IMAGE_OWNER = 'site_template_install';

    /** Longitudes máximas por tipo de campo. */
    private const MAX_TEXT = 200;

    private const MAX_TEXTAREA = 2000;

    private const MAX_LIST_ITEMS = 20;

    public function __construct(
        private readonly PublicImageStore $images,
        private readonly AuditLogger $audit,
        private readonly SiteTemplateService $templates,
        private readonly SiteConnection $connection,
    ) {}

    /**
     * Plantillas que la empresa puede elegir: las publicadas por la operadora.
     *
     * @return list<array{code: string, name: string, segment: string, description: ?string, version_id: string, version_label: string, design: array<string, string>}>
     */
    public function templates(): array
    {
        return SiteTemplateVersion::query()->withoutGlobalScope('organization')->where('status', 'published')
            ->whereHas('template', fn ($q) => $q->withoutGlobalScope('organization')->where('status', 'published')->whereIn('organization_id', Organization::query()->operators()->select('id')))
            ->with(['template' => fn ($q) => $q->withoutGlobalScope('organization')])->get()->sortBy('template.sort_order')
            ->map(fn (SiteTemplateVersion $v): array => ['code' => $v->template->code, 'name' => $v->template->name, 'segment' => $v->template->segment, 'description' => $v->template->description,
                'version_id' => $v->id, 'version_label' => $v->version_label, 'design' => $this->design($v)])->values()->all();
    }

    /**
     * Elige o cambia la plantilla. Solo cambia el borrador: el público sigue viendo la anterior hasta publicar.
     * Los textos ya escritos se conservan en las secciones que ambas plantillas comparten.
     */
    public function choose(string $versionId): SiteTemplateInstall
    {
        if (! in_array($versionId, array_column($this->templates(), 'version_id'), true)) {
            throw ProblemException::validation(['site_template_version_id' => ['Elija una de las plantillas disponibles.']]);
        }
        $version = SiteTemplateVersion::query()->withoutGlobalScope('organization')->findOrFail($versionId);
        $install = $this->currentInstall();
        if ($install === null) {
            $brand = Brand::query()->where('status', 'active')->orderBy('created_at')->value('id') ?? throw ProblemException::validation(['brand_id' => ['Su empresa aún no tiene una marca activa.']]);

            return $this->templates->createInstall((string) $brand, $version, null)->load('brand:id,name,code,domain');
        }
        $before = ['site_template_version_id' => $install->site_template_version_id];
        $install->forceFill(['site_template_version_id' => $version->id])->save();
        $this->audit->record('my_site.template_changed', 'site_template_install', $install->id, $before, ['site_template_version_id' => $version->id]);

        return $install->refresh()->load('brand:id,name,code,domain');
    }

    /** Diseño del manifiesto. Vacío en las plantillas de una sola página (v1). @return array<string, string> */
    public function design(?SiteTemplateVersion $version): array
    {
        $d = $version?->manifest['diseno'] ?? [];

        return is_array($d) ? array_map('strval', $d) : [];
    }

    /** Versión publicada más nueva de la misma plantilla, si el borrador usa una anterior. */
    public function latestVersionId(?SiteTemplateVersion $version): ?string
    {
        $id = $version === null ? null : SiteTemplateVersion::query()->withoutGlobalScope('organization')->where('site_template_id', $version->site_template_id)->where('status', 'published')->value('id');

        return $id === $version?->id ? null : $id;
    }

    /** Versión con la que se dibuja lo publicado; el borrador puede usar otra. */
    public function publishedVersion(SiteTemplateInstall $install): ?SiteTemplateVersion
    {
        return $install->published_version_id === null ? $this->version($install)
            : SiteTemplateVersion::query()->withoutGlobalScope('organization')->with(['template' => fn ($q) => $q->withoutGlobalScope('organization')])->find($install->published_version_id);
    }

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
                    'default' => $campo['default'] ?? match ($campo['type']) {
                        'lista', 'pares' => [], 'si_no' => false, default => ''
                    },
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

    /** Sube una imagen del sitio. No cambia el contenido: el editor la guarda en su campo. */
    public function uploadImage(SiteTemplateInstall $install, UploadedFile $file, bool $logo): string
    {
        return $this->images->store($file, self::IMAGE_OWNER, (string) $install->id, $logo ? 600 : 1800);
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
                'published_version_id' => $install->site_template_version_id,
            ])->save();
            $this->connection->connect($install);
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
        // Laravel convierte en null los textos vacíos de la petición: un campo vacío es válido y borra el texto.
        if (in_array($type, ['text', 'textarea', 'imagen'], true)) {
            $value ??= '';
        }
        if (is_array($value)) {
            $value = array_map(fn (mixed $v): mixed => $v ?? '', $value);
        }

        return match ($type) {
            'text' => is_string($value) && mb_strlen($value) <= self::MAX_TEXT
                ? [true, trim($value)]
                : [false, 'Debe ser texto de hasta '.self::MAX_TEXT.' caracteres.'],
            'textarea' => is_string($value) && mb_strlen($value) <= self::MAX_TEXTAREA
                ? [true, trim($value)]
                : [false, 'Debe ser texto de hasta '.self::MAX_TEXTAREA.' caracteres.'],
            'lista' => $this->validateList($value),
            'pares' => $this->validatePairs($value),
            'imagen' => $value === '' || (is_string($value) && Str::isUuid($value) && $this->images->belongs($value, self::IMAGE_OWNER)) ? [true, $value] : [false, 'Suba otra vez la imagen.'],
            'si_no' => is_bool($value) ? [true, $value] : [false, 'Debe ser sí o no.'],
            default => [false, 'Tipo de campo no soportado.'],
        };
    }

    /** Lista de {titulo, texto}: ventajas, preguntas. @return array{0:bool,1:mixed} */
    private function validatePairs(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > self::MAX_LIST_ITEMS) {
            return [false, 'Debe ser una lista de hasta '.self::MAX_LIST_ITEMS.' elementos.'];
        }
        $out = [];
        foreach ($value as $item) {
            $title = is_array($item) ? ($item['titulo'] ?? '') : null;
            $text = is_array($item) ? ($item['texto'] ?? '') : null;
            if (! is_string($title) || ! is_string($text) || mb_strlen($title) > self::MAX_TEXT || mb_strlen($text) > self::MAX_TEXTAREA) {
                return [false, 'Cada elemento lleva un título de hasta '.self::MAX_TEXT.' caracteres y un texto de hasta '.self::MAX_TEXTAREA.'.'];
            }
            if (trim($title) !== '') {
                $out[] = ['titulo' => trim($title), 'texto' => trim($text)];
            }
        }

        return [true, $out];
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
