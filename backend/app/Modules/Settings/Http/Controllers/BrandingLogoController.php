<?php

declare(strict_types=1);

namespace App\Modules\Settings\Http\Controllers;

use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Subida de la imagen de logo del branding (ajuste portal.login_branding).
 * POST /api/v1/admin/branding/logo (permiso settings.setting.update).
 *
 * El login del portal es público, así que la imagen se guarda en el disco
 * `public` bajo una ruta por organización y se devuelve una URL absoluta a la
 * ruta pública que la sirve (GET /api/v1/public/branding-logo/{org}/{file}, en
 * PublicBrandingController): así la sirve la propia app (que monta el volumen de
 * storage), sin depender de que el servidor web exponga /storage. La pantalla
 * guarda esa URL en el campo logo_url del ajuste. No crea un documento de Files
 * (esos son privados): es un activo público de marca.
 */
final class BrandingLogoController
{
    /** @var array<string, string> MIME permitido => extensión. */
    private const IMAGE_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CurrentOrganization $organization,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $maxBytes = (int) config('hub.files.max_bytes', 10 * 1024 * 1024);
        $maxKb = max(1, intdiv($maxBytes, 1024));

        $request->validate([
            'file' => ['required', 'file', 'image', 'mimetypes:'.implode(',', array_keys(self::IMAGE_EXTENSIONS)), 'max:'.$maxKb],
        ]);

        $file = $request->file('file');
        $mime = (string) $file->getMimeType();
        if (! isset(self::IMAGE_EXTENSIONS[$mime])) {
            return response()->json([
                'type' => 'about:blank',
                'title' => 'Tipo de imagen no permitido',
                'status' => 422,
                'errors' => ['file' => ['Use una imagen PNG, JPG o WebP.']],
            ], 422);
        }

        $orgId = $this->organization->id();
        $name = 'logo-'.Str::ulid()->toBase32().'.'.self::IMAGE_EXTENSIONS[$mime];
        $disk = (string) config('hub.branding.disk', 'public');
        $path = $file->storeAs('branding/'.$orgId, $name, $disk);

        // URL absoluta a la ruta pública que sirve la imagen desde la app (no /storage).
        $url = url('api/v1/public/branding-logo/'.$orgId.'/'.$name);

        $this->audit->record('branding.logo_uploaded', 'setting', null, null, null, [
            'key' => 'portal.login_branding',
            'path' => $path,
            'url' => $url,
            'bytes' => $file->getSize(),
        ]);

        return response()->json(['url' => $url, 'path' => $path], 201);
    }
}
