<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\WebConnector\Contracts\CaptchaVerifier;

/** Verificador inerte: sin proveedor no verifica ni bloquea (lo usa el binding por defecto en pruebas que no configuran captcha). */
final class NullCaptchaVerifier implements CaptchaVerifier
{
    public function enabled(): bool
    {
        return false;
    }

    public function verify(?string $token, string $visitorIp): bool
    {
        return false;
    }

    public function provider(): ?string
    {
        return null;
    }

    public function siteKey(): ?string
    {
        return null;
    }
}
