<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Controllers;

use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Services\BrandPalette;
use App\Modules\Files\Contracts\PublicImageStore;
use App\Modules\Identity\Models\Organization;
use App\Modules\Tenancy\Support\TenantDomainHostResolver;
use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Services\MySiteService;
use App\Modules\WebConnector\Services\SiteCatalog;
use App\Modules\WebConnector\Services\SiteCodeBlockService;
use App\Modules\WebConnector\Services\SiteConnection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Renderiza el sitio comercial del inquilino con Blade (fase 2), el mismo motor que la
 * web comercial; NO WordPress. Dos entradas:
 *  - preview({install}): borrador (`content`), tras una URL FIRMADA (la firma es la
 *    credencial; se abre en el iframe del editor sin sesión, por eso se lee sin scope).
 *  - show({install}): el sitio PUBLICADO (`published_content`); 404 si aún no se publicó.
 * Colores del tema publicado de la marca; sin logotipo subido se muestra el nombre de la marca.
 */
final class SiteRenderController
{
    public function __construct(
        private readonly MySiteService $site,
        private readonly SiteCodeBlockService $codeBlocks,
        private readonly SiteCatalog $catalog,
        private readonly SiteConnection $connection,
        private readonly PublicImageStore $images,
    ) {}

    public function preview(string $install): Response
    {
        $model = SiteTemplateInstall::query()->withoutGlobalScope('organization')->findOrFail($install);

        return $this->render($model, (array) ($model->content ?: []), preview: true, page: trim((string) request()->query('p', ''), '/'));
    }

    public function show(string $install, string $page = ''): Response
    {
        $model = SiteTemplateInstall::query()->withoutGlobalScope('organization')->findOrFail($install);
        $published = (array) ($model->published_content ?: []);
        if ($published === []) {
            abort(404);
        }

        return $this->render($model, $published, preview: false, page: trim($page, '/'), base: route('sitio.publico', ['install' => $install], false));
    }

    /** Logotipo o foto de un sitio. Solo entrega imágenes subidas desde «Mi sitio»; el id no se adivina y no cambia. */
    public function image(string $image): StreamedResponse
    {
        $file = $this->images->open($image, MySiteService::IMAGE_OWNER) ?? abort(404);

        return response()->stream(function () use ($file): void {
            fpassthru($file['stream']);
            fclose($file['stream']);
        }, 200, ['Content-Type' => $file['mime'], 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'"]);
    }

    /**
     * Enrutado por host (Tramo 4): si el host pertenece a un inquilino con sitio PUBLICADO,
     * devuelve el sitio renderizado para servirlo en la raíz; si no, null (el que llama
     * decide: landing comercial o redirección al panel). No sirve nada en el host `panel.*`.
     * Gobernado por la bandera `hub.tenancy.serve_tenant_sites` (apagada hasta tener wildcard).
     */
    public function renderForHost(string $host, string $page = ''): ?Response
    {
        $install = $this->publishedInstallForHost(strtolower($host));

        return $install === null
            ? null
            : $this->render($install, (array) ($install->published_content ?: []), preview: false, page: $page);
    }

    /**
     * Resuelve la instalación PUBLICADA del inquilino a partir del host:
     *  - subdominio `<label>.<base_domain>` de un inquilino activo, o
     *  - dominio propio (`brands.domain`) de una marca de un inquilino.
     * El host del panel y los hosts del operador (landing comercial) nunca resuelven aquí.
     */
    private function publishedInstallForHost(string $host): ?SiteTemplateInstall
    {
        if ($host === '' || str_starts_with($host, 'panel.')) {
            return null;
        }

        $base = strtolower(trim((string) config('hub.tenancy.base_domain', '')));
        $orgId = null;
        if ($base !== '' && $host !== $base && str_ends_with($host, '.'.$base)) {
            $label = substr($host, 0, -(strlen($base) + 1));
            if ($label !== '' && ! in_array($label, ['www', 'panel'], true) && ! str_contains($label, '.')
                && preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', $label) === 1) {
                $orgId = Organization::query()->tenants()
                    ->where('subdomain', $label)->whereNull('deleted_at')->where('status', 'active')
                    ->value('id');
            }
        }

        // Dominio propio verificado para la web (Mis dominios).
        $custom = TenantDomainHostResolver::activeCustom($host);
        if ($orgId === null && $custom?->kind === 'custom_site') {
            $orgId = $custom->organization_id;
        }

        // Marcas candidatas: la(s) del inquilino del subdominio, o una marca de inquilino
        // cuyo dominio propio coincida exactamente con el host (nunca una marca del operador).
        $brandIds = Brand::query()->withoutGlobalScope('organization')
            ->when($orgId !== null,
                fn ($q) => $q->where('organization_id', $orgId),
                fn ($q) => $q->whereRaw('lower(domain) = ?', [$host])
                    ->whereIn('organization_id', Organization::query()->tenants()
                        ->whereNull('deleted_at')->where('status', 'active')->select('id')))
            ->pluck('id');

        if ($brandIds->isEmpty()) {
            return null;
        }

        return SiteTemplateInstall::query()->withoutGlobalScope('organization')
            ->whereIn('brand_id', $brandIds)
            ->whereNotNull('content_published_at')
            ->latest('content_published_at')
            ->first();
    }

    /** @param array<string,mixed> $content */
    private function render(SiteTemplateInstall $model, array $content, bool $preview, string $page = '', string $base = ''): Response
    {
        $version = $preview ? $this->site->version($model) : $this->site->publishedVersion($model);
        $schema = $this->site->schema($version);
        $design = $this->site->design($version);
        if ($design !== []) {
            return $this->renderPage($model, $this->site->withDefaults($content, $schema), $design, $preview, $page, $base);
        }
        abort_if($page !== '', 404); // plantilla de una sola página (v1)
        $brand = Brand::query()->withoutGlobalScope('organization')->find($model->brand_id);

        $data = $this->site->withDefaults($content, $schema);
        $plans = $this->site->sellablePlans($model);

        // En la VISTA PREVIA (no en el sitio publicado) rellenamos las secciones que el
        // revendedor aún no configuró con ejemplos, para que vea el diseño completo y no
        // una sección vacía. El sitio público nunca muestra datos de ejemplo: ahí solo va
        // lo real (planes del catálogo, contacto que el revendedor escribió).
        if ($preview) {
            $data = $this->site->withPreviewExamples($data);
            if ($plans === []) {
                $plans = $this->site->examplePlans();
            }
        }

        // Bloques de código de terceros SOLO en el sitio público publicado: en la vista
        // previa no se inyectan (dispararían la analítica/píxel en cada previsualización).
        $code = $preview
            ? ['head' => '', 'body_end' => '', 'has_blocks' => false]
            : $this->codeBlocks->renderedFor($model);

        $html = view('sitio.show', [
            'brandName' => $brand?->name ?? 'Mi sitio',
            'palette' => $brand !== null ? BrandPalette::forBrand($brand) : BrandPalette::vars([]),
            'data' => $data,
            'plans' => $plans,
            'preview' => $preview,
            'codeHead' => $code['head'],
            'codeBodyEnd' => $code['body_end'],
        ])->render();

        $headers = [
            'Content-Type' => 'text/html; charset=utf-8',
            // Página autocontenida (estilos en línea); sin recursos externos. Si el
            // revendedor añadió bloques de código (analítica, píxel, chat), se permiten
            // scripts/recursos de terceros por https: SOLO en su sitio público publicado.
            'Content-Security-Policy' => $code['has_blocks']
                ? "default-src 'self' https:; script-src 'unsafe-inline' 'unsafe-eval' https:; style-src 'unsafe-inline' https:; img-src https: data:; connect-src https:; frame-src https:; font-src https: data:"
                : "default-src 'none'; style-src 'unsafe-inline'; img-src data:",
        ];
        if ($preview) {
            $headers['X-Robots-Tag'] = 'noindex, nofollow';
            $headers['Cache-Control'] = 'no-store';
        }

        return response($html, 200, $headers);
    }

    /**
     * Plantillas con varias páginas (docs/00 §32). La compra, el buscador de dominios, el contacto y el Libro de
     * Reclamaciones los pone el widget (docs/15), con la clave publicable del sitio. En la vista previa no se carga.
     *
     * @param  array<string, array<string, mixed>>  $data
     * @param  array<string, string>  $design
     */
    private function renderPage(SiteTemplateInstall $model, array $data, array $design, bool $preview, string $page, string $base): Response
    {
        $brand = Brand::query()->withoutGlobalScope('organization')->find($model->brand_id);
        $categories = $this->catalog->categories($model);
        $extensions = $this->catalog->extensions($model);
        if ($preview) {
            $data = $this->site->withPreviewExamples($data);
            if ($categories === []) {
                $categories = [['code' => 'ejemplo', 'name' => 'Planes de ejemplo', 'cycles' => ['monthly' => 'Mensual'], 'plans' => array_map(
                    static fn (array $p): array => ['code' => '', 'cycle' => 'monthly', 'name' => $p['name'], 'tagline' => $p['tagline'], 'highlights' => ['Así se verá su plan'], 'featured' => $p['featured'], 'price' => $p['price'], 'period' => 'mes', 'renewal' => null, 'tax_included' => true], $this->site->examplePlans())]];
            }
        }
        $legal = $this->catalog->legalPages($model);
        $showDomains = $extensions !== [] && ($data['dominios']['mostrar'] ?? true) !== false;
        $link = $preview
            ? static fn (string $p = '', array $q = []): string => url()->current().'?'.http_build_query(array_diff_key(request()->query(), ['p' => 1, 'ciclo' => 1]) + array_filter(['p' => $p]) + $q)
            : static fn (string $p = '', array $q = []): string => ($p === '' ? ($base === '' ? '/' : $base) : $base.'/'.$p).($q === [] ? '' : '?'.http_build_query($q));

        $category = str_starts_with($page, 'planes/') ? collect($categories)->firstWhere('code', substr($page, 7)) : null;
        $document = isset($legal[$page]) ? $this->catalog->legal($model, $page) : null;
        $view = match (true) {
            $page === '' => 'inicio', $page === 'planes' => 'planes', $category !== null => 'planes',
            $page === 'dominios' && $showDomains => 'dominios', $page === 'nosotros' && trim((string) ($data['nosotros']['texto'] ?? '')) !== '' => 'nosotros',
            $page === 'contacto' => 'contacto', $page === 'libro-de-reclamaciones' => 'libro', $document !== null => 'legal', default => 'no-encontrada',
        };
        // Se vende solo con sitio conectado y condiciones publicadas; la compra en sí la autoriza el servidor (RN-WCN-026).
        $widget = $preview || $model->embed_key === null ? null : ['src' => rtrim((string) config('app.url'), '/').'/embed/v1/hub-embed.js', 'key' => $model->embed_key, 'terms' => isset($legal['terminos-y-condiciones']) ? $link('terminos-y-condiciones') : null];
        $code = $preview ? ['head' => '', 'body_end' => '', 'has_blocks' => false] : $this->codeBlocks->renderedFor($model);
        $dark = ($design['estilo'] ?? '') === 'oscuro';
        $portal = TenantDomainHostResolver::activePortalHostForOrganization((string) $model->organization_id);

        $html = view('sitio.paginas.'.$view, [
            'brand' => $brand?->name ?? 'Mi sitio', 'c' => BrandPalette::forBrand($brand ?? new Brand, $dark ? 'dark' : 'light'), 'dark' => $dark, 'design' => $design, 'd' => $data, 'preview' => $preview, 'page' => $page, 'link' => $link,
            't' => static fn (string $s, string $k): string => is_string($data[$s][$k] ?? null) ? trim($data[$s][$k]) : '',
            'img' => static fn (string $s, string $k): ?string => is_string($data[$s][$k] ?? null) && Str::isUuid($data[$s][$k]) ? '/sitio/imagen/'.$data[$s][$k] : null,
            'pairs' => static fn (string $s): array => array_values(array_filter((array) ($data[$s]['items'] ?? []), static fn ($i): bool => is_array($i) && trim((string) ($i['titulo'] ?? '')) !== '')),
            'categories' => $categories, 'category' => $category, 'extensions' => $extensions, 'showDomains' => $showDomains, 'legal' => $legal, 'document' => $document, 'widget' => $widget,
            'portalUrl' => $portal !== null ? "https://{$portal}/portal/" : rtrim((string) config('hub.billing.card_gateway.portal_url'), '/').'/',
            'canonical' => $preview ? null : rtrim($this->connection->url($model), '/').($page === '' ? '/' : '/'.$page), 'codeHead' => $code['head'], 'codeBodyEnd' => $code['body_end'],
        ])->render();

        $api = (string) preg_replace('#^(https?://[^/]+).*#', '$1', (string) config('app.url'));
        $headers = ['Content-Type' => 'text/html; charset=utf-8', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Content-Security-Policy' => $code['has_blocks']
                ? "default-src 'self' https:; script-src 'unsafe-inline' 'unsafe-eval' https:; style-src 'unsafe-inline' https:; img-src https: data:; connect-src https:; frame-src https:; font-src https: data:"
                : "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; base-uri 'none'".($widget === null ? '' : "; script-src {$api}; connect-src {$api}")];
        if ($preview) {
            $headers += ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store'];
        }

        return response($html, $view === 'no-encontrada' ? 404 : 200, $headers);
    }
}
