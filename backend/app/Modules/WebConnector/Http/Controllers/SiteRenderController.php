<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Controllers;

use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Services\BrandPalette;
use App\Modules\Identity\Models\Organization;
use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Services\MySiteService;
use App\Modules\WebConnector\Services\SiteCodeBlockService;
use Illuminate\Http\Response;

/**
 * Renderiza el sitio comercial del inquilino con Blade (fase 2), el mismo motor que la
 * web comercial; NO WordPress. Dos entradas:
 *  - preview({install}): borrador (`content`), tras una URL FIRMADA (la firma es la
 *    credencial; se abre en el iframe del editor sin sesión, por eso se lee sin scope).
 *  - show({install}): el sitio PUBLICADO (`published_content`); 404 si aún no se publicó.
 * Las imágenes de secciones quedan para cuando haya S3; aquí se usa el nombre de marca
 * como logotipo de texto y los colores del tema publicado de la marca.
 */
final class SiteRenderController
{
    public function __construct(
        private readonly MySiteService $site,
        private readonly SiteCodeBlockService $codeBlocks,
    ) {}

    public function preview(string $install): Response
    {
        $model = SiteTemplateInstall::query()->withoutGlobalScope('organization')->findOrFail($install);

        return $this->render($model, (array) ($model->content ?: []), preview: true);
    }

    public function show(string $install): Response
    {
        $model = SiteTemplateInstall::query()->withoutGlobalScope('organization')->findOrFail($install);
        $published = (array) ($model->published_content ?: []);
        if ($published === []) {
            abort(404);
        }

        return $this->render($model, $published, preview: false);
    }

    /**
     * Enrutado por host (Tramo 4): si el host pertenece a un inquilino con sitio PUBLICADO,
     * devuelve el sitio renderizado para servirlo en la raíz; si no, null (el que llama
     * decide: landing comercial o redirección al panel). No sirve nada en el host `panel.*`.
     * Gobernado por la bandera `hub.tenancy.serve_tenant_sites` (apagada hasta tener wildcard).
     */
    public function renderForHost(string $host): ?Response
    {
        $install = $this->publishedInstallForHost(strtolower($host));

        return $install === null
            ? null
            : $this->render($install, (array) ($install->published_content ?: []), preview: false);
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
    private function render(SiteTemplateInstall $model, array $content, bool $preview): Response
    {
        $version = $this->site->version($model);
        $schema = $this->site->schema($version);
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
}
