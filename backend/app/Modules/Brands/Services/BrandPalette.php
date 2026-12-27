<?php

declare(strict_types=1);

namespace App\Modules\Brands\Services;

use App\Modules\Brands\Models\Brand;

/**
 * Deriva una paleta de variables CSS (primario, fondo, texto, acentos, fuente) a
 * partir de los tokens de un tema de marca, con defaults seguros y contraste WCAG.
 * Compartida por la vista previa de temas (Brands) y el renderizado del sitio
 * comercial del inquilino (WebConnector), para que ambos usen los mismos colores.
 */
final class BrandPalette
{
    /**
     * Variables de color/fuente de un modo ('light'|'dark') a partir de los tokens.
     *
     * @param  array<string, mixed>  $tokens
     * @return array<string, string>
     */
    public static function vars(array $tokens, string $mode = 'light'): array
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
            'bestAccentFg' => self::bestFg($accent),
            'bg' => $bg, 'fg' => $fg, 'soft' => self::mix($bg, $primary, 0.08),
            'line' => self::mix($bg, $fg, 0.14), 'mut' => self::mix($fg, $bg, 0.38),
            'font' => self::fontCss(self::findFont($tokens)),
        ];
    }

    /** Variables de la marca a partir de su tema publicado (`brands.theme.tokens`), o defaults si no tiene. */
    public static function forBrand(Brand $brand, string $mode = 'light'): array
    {
        // La mayoría de inquilinos aún no tienen tema (brands.theme = null): se evita el
        // acceso a índice sobre null antes de leer los tokens.
        $theme = is_array($brand->theme) ? $brand->theme : [];
        $tokens = is_array($theme['tokens'] ?? null) ? $theme['tokens'] : [];

        return self::vars($tokens, $mode);
    }

    public static function full(string $hex, string $default): string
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

    public static function bestFg(string $bg): string
    {
        return self::contrast($bg, '#ffffff') >= self::contrast($bg, '#111827') ? '#ffffff' : '#111827';
    }

    public static function mix(string $a, string $b, float $t): string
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
    public static function findFont(array $tokens): string
    {
        $found = '';
        array_walk_recursive($tokens, function ($v, $k) use (&$found): void {
            if ($found === '' && is_string($v) && $v !== '' && preg_match('/font/i', (string) $k) === 1) {
                $found = $v;
            }
        });

        return $found;
    }

    public static function fontCss(string $f): string
    {
        if ($f === '' || $f === 'Sistema') {
            return 'system-ui,-apple-system,"Segoe UI",Roboto,sans-serif';
        }

        // Se imprime tal cual dentro de <style>: solo letras, números, espacios y guiones.
        return '"'.preg_replace('/[^\p{L}\p{N} _-]/u', '', $f).'",system-ui,sans-serif';
    }
}
