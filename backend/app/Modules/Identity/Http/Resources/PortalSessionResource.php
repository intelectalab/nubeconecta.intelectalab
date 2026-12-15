<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Models\UserSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Sesión propia del cliente en el portal. Nunca expone el hash del token. */
final class PortalSessionResource extends JsonResource
{
    public function __construct(UserSession $resource, private readonly bool $current = false)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        /** @var UserSession $s */
        $s = $this->resource;

        return [
            'id' => $s->id,
            'device' => $s->device_label ?: self::deviceFromUserAgent($s->user_agent),
            'ip' => $s->ip,
            'last_activity_at' => $s->last_activity_at?->toIso8601ZuluString(),
            'created_at' => $s->created_at?->toIso8601ZuluString(),
            'is_current' => $this->current,
        ];
    }

    public static function deviceFromUserAgent(?string $ua): string
    {
        if ($ua === null || trim($ua) === '') {
            return 'Dispositivo desconocido';
        }
        $os = match (true) {
            (bool) preg_match('/Android/i', $ua) => 'Android',
            (bool) preg_match('/iPhone|iPad|iPod/i', $ua) => 'iPhone/iPad',
            (bool) preg_match('/Windows/i', $ua) => 'Windows',
            (bool) preg_match('/Mac OS X|Macintosh/i', $ua) => 'Mac',
            (bool) preg_match('/CrOS/i', $ua) => 'ChromeOS',
            (bool) preg_match('/Linux/i', $ua) => 'Linux',
            default => null,
        };
        $browser = match (true) {
            (bool) preg_match('/Edg(e|A|iOS)?\//i', $ua) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/i', $ua) => 'Opera',
            (bool) preg_match('/Firefox|FxiOS/i', $ua) => 'Firefox',
            (bool) preg_match('/Chrome|CriOS/i', $ua) => 'Chrome',
            (bool) preg_match('/Safari/i', $ua) => 'Safari',
            default => null,
        };
        if ($browser === null && $os === null) {
            return 'Dispositivo desconocido';
        }

        return trim(($browser ?? 'Navegador').($os !== null ? " en {$os}" : ''));
    }
}
