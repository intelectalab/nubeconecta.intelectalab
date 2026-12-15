<?php

declare(strict_types=1);

namespace App\Modules\Brands\Http\Controllers;

use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\BrandThemeVersion;
use App\Modules\Brands\Services\BrandPalette;
use App\Modules\Brands\Services\BrandResolver;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Sin permisos: GET /api/v1/public/brand-themes/{brand} (tokens publicados por
 * código de marca, para el portal y el carrito; JSON que consume el frontend) y
 * la vista previa firmada GET /api/v1/public/brand-theme-previews/{token}, que
 * devuelve una PÁGINA HTML con el tema aplicado (para abrir/compartir el enlace);
 * 404 si venció; nunca se indexa.
 */
final class PublicBrandThemeController
{
    public function show(BrandResolver $resolver, string $brand): JsonResponse
    {
        $model = $resolver->forCode($brand) ?? throw ProblemException::notFound();

        return response()->json(['data' => $this->present($model, $model->theme ?: null)])
            ->header('Cache-Control', 'public, max-age=60');
    }

    public function preview(string $token): Response
    {
        // El token firmado (hash + vencimiento) es la credencial: la vista previa se
        // abre fuera de sesión, así que se resuelve sin el scope de organización.
        $version = BrandThemeVersion::query()
            ->withoutGlobalScope('organization')
            ->where('preview_token_hash', hash('sha256', $token))
            ->where('preview_expires_at', '>', now())
            ->first() ?? throw new ProblemException(404, 'not_found', null, [], ['X-Robots-Tag' => 'noindex, nofollow']);
        $brand = Brand::query()->withoutGlobalScope('organization')->findOrFail($version->brand_id);

        $tokens = is_array($version->tokens) ? $version->tokens : [];
        $surfaces = is_array($version->surfaces) && $version->surfaces !== [] ? $version->surfaces : ['portal'];

        $html = view('brands::theme-preview', [
            'brand' => $brand->name,
            'status' => $version->status,
            'surfaces' => array_values(array_intersect(['portal', 'admin', 'email'], $surfaces)) ?: ['portal'],
            'light' => BrandPalette::vars($tokens, 'light'),
            'dark' => BrandPalette::vars($tokens, 'dark'),
        ])->render();

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store',
            // Página autocontenida: solo estilos en línea, sin recursos externos.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:",
        ]);
    }

    /** @param array<string, mixed>|null $theme */
    private function present(Brand $brand, ?array $theme): array
    {
        return [
            'brand' => ['code' => $brand->code, 'name' => $brand->name, 'locale' => $brand->locale],
            'theme' => $theme,
        ];
    }
}
