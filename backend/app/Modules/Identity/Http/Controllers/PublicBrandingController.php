<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Shared\Branding\LoginBrandingSanitizer;
use App\Shared\Settings\SettingsReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Branding del login del portal, público y anónimo (pre-login). Un solo login
 * global: lee el ajuste global `portal.login_branding`, lo sanea y lo entrega.
 * Sin datos del cliente ni de la organización; cacheable por cualquiera.
 */
final class PublicBrandingController
{
    public function __construct(
        private readonly SettingsReader $settings,
        private readonly LoginBrandingSanitizer $sanitizer,
    ) {}

    public function loginBranding(Request $request): JsonResponse
    {
        $data = $this->sanitizer->sanitize($this->settings->get('portal.login_branding'));

        $response = response()->json(['data' => $data]);
        $response->setEtag(sha1((string) $response->getContent()));
        // Caché corta + stale-while-revalidate: un cambio del admin se ve en ~60s,
        // pero la respuesta se sirve rápida (revalida en segundo plano hasta 10 min).
        $response->headers->set('Cache-Control', 'public, max-age=60, stale-while-revalidate=600');
        $response->isNotModified($request); // 304 sin cuerpo si coincide If-None-Match

        return $response;
    }

    /**
     * Sirve la imagen de logo del branding, pública y anónima (la carga el login
     * del portal). La guarda el panel en el disco `public` bajo branding/{org}/,
     * y aquí la entrega la propia app (que monta el volumen de storage), sin
     * depender de que el servidor web exponga /storage. Los parámetros van
     * acotados por regex (sin barras ni «..»): no hay salto de directorio.
     */
    public function logo(string $org, string $file): StreamedResponse
    {
        if (preg_match('/^[0-9A-Za-z-]{10,40}$/', $org) !== 1
            || preg_match('/^logo-[0-9A-Za-z]+\.(png|jpe?g|webp)$/', $file) !== 1) {
            abort(404);
        }

        /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
        $disk = Storage::disk((string) config('hub.branding.disk', 'public'));
        $path = 'branding/'.$org.'/'.$file;
        if (! $disk->exists($path)) {
            abort(404);
        }

        return $disk->response($path, $file, [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
