<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Controllers;

use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Services\BrandPalette;
use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Services\MySiteService;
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
    public function __construct(private readonly MySiteService $site) {}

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

    /** @param array<string,mixed> $content */
    private function render(SiteTemplateInstall $model, array $content, bool $preview): Response
    {
        $version = $this->site->version($model);
        $schema = $this->site->schema($version);
        $brand = Brand::query()->withoutGlobalScope('organization')->find($model->brand_id);

        $html = view('sitio.show', [
            'brandName' => $brand?->name ?? 'Mi sitio',
            'palette' => $brand !== null ? BrandPalette::forBrand($brand) : BrandPalette::vars([]),
            'data' => $this->site->withDefaults($content, $schema),
            'preview' => $preview,
        ])->render();

        $headers = [
            'Content-Type' => 'text/html; charset=utf-8',
            // Página autocontenida (estilos en línea); sin recursos externos.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:",
        ];
        if ($preview) {
            $headers['X-Robots-Tag'] = 'noindex, nofollow';
            $headers['Cache-Control'] = 'no-store';
        }

        return response($html, 200, $headers);
    }
}
