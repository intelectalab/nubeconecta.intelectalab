<?php

declare(strict_types=1);

namespace App\Modules\Brands\Http\Controllers;

use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\BrandThemeVersion;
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
        $font = self::fontCss(self::findFont($tokens));

        $html = view('brands::theme-preview', [
            'brand' => $brand->name,
            'status' => $version->status,
            'surfaces' => array_values(array_intersect(['portal', 'admin', 'email'], $surfaces)) ?: ['portal'],
            'light' => self::surfaceVars($tokens, 'light', $font),
            'dark' => self::surfaceVars($tokens, 'dark', $font),
        ])->render();

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store',
            // Página autocontenida: solo estilos en línea, sin recursos externos.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:",
        ]);
    }

    /**
     * @param  array<string, mixed>  $tokens
     * @return array<string, string>  variables de color/fuente del mock para un modo
     */
    private static function surfaceVars(array $tokens, string $mode, string $font): array
    {
        $colors = $tokens['colors'] ?? null;
        $palette = is_array($colors) && is_array($colors[$mode] ?? null) ? $colors[$mode] : [];
        $dark = $mode === 'dark';
        $primary = self::full((string) ($palette['primary'] ?? ''), '#0a3fc4');
        $secondary = self::full((string) ($palette['secondary'] ?? ''), '#324c75');
        $accent = self::full((string) ($palette['accent'] ?? ''), '#ef9c24');
        $bg = self::full((string) ($palette['background'] ?? ''), $dark ? '#0f172a' : '#ffffff');
        $fg = self::full((string) ($palette['text'] ?? ''), self::bestFg($bg));

        return [
            'primary' => $primary, 'pfg' => self::bestFg($primary), 'secondary' => $secondary, 'accent' => $accent,
            'bg' => $bg, 'fg' => $fg, 'soft' => self::mix($bg, $primary, 0.08),
            'line' => self::mix($bg, $fg, 0.14), 'mut' => self::mix($fg, $bg, 0.38), 'font' => $font,
        ];
    }

    private static function full(string $hex, string $default): string
    {
        $h = strtolower(trim($hex));
        if (preg_match('/^#[0-9a-f]{3}$/', $h)) {
            $h = '#'.$h[1].$h[1].$h[2].$h[2].$h[3].$h[3];
        }

        return preg_match('/^#[0-9a-f]{6}$/', $h) === 1 ? $h : $default;
    }

    /** @return array{0:int,1:int,2:int} */
    private static function rgb(string $hex): array
    {
        $h = ltrim($hex, '#');

        return [(int) hexdec(substr($h, 0, 2)), (int) hexdec(substr($h, 2, 2)), (int) hexdec(substr($h, 4, 2))];
    }

    private static function lum(string $hex): float
    {
        $weights = [0.2126, 0.7152, 0.0722];
        $acc = 0.0;
        foreach (self::rgb($hex) as $i => $v) {
            $c = $v / 255;
            $c = $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            $acc += $c * $weights[$i];
        }

        return $acc;
    }

    private static function contrast(string $a, string $b): float
    {
        $x = self::lum($a);
        $y = self::lum($b);

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    private static function bestFg(string $bg): string
    {
        return self::contrast($bg, '#ffffff') >= self::contrast($bg, '#111827') ? '#ffffff' : '#111827';
    }

    private static function mix(string $a, string $b, float $t): string
    {
        $A = self::rgb($a);
        $B = self::rgb($b);
        $out = '#';
        foreach ($A as $i => $v) {
            $out .= str_pad(dechex((int) round($v * (1 - $t) + $B[$i] * $t)), 2, '0', STR_PAD_LEFT);
        }

        return $out;
    }

    /** @param array<string, mixed> $tokens */
    private static function findFont(array $tokens): string
    {
        $found = '';
        array_walk_recursive($tokens, function ($v, $k) use (&$found): void {
            if ($found === '' && is_string($v) && $v !== '' && preg_match('/font/i', (string) $k) === 1) {
                $found = $v;
            }
        });

        return $found;
    }

    private static function fontCss(string $f): string
    {
        if ($f === '' || $f === 'Sistema') {
            return 'system-ui,-apple-system,"Segoe UI",Roboto,sans-serif';
        }

        return '"'.str_replace('"', '', $f).'",system-ui,sans-serif';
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
