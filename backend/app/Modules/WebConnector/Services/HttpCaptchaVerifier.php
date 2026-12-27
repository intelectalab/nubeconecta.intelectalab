<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\WebConnector\Contracts\CaptchaVerifier;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Verificador de captcha del lado del servidor (RN 548). El proveedor y la clave
 * pública se leen de ajustes (web_connector.captcha.provider / .site_key); la
 * clave secreta vive en la Bóveda (secrets de la organización actual con
 * kind = 'other' y name = 'captcha'). Soporta Cloudflare Turnstile, hCaptcha y
 * reCAPTCHA, que comparten el
 * mismo contrato de verificación (secret + response + remoteip → { success }).
 *
 * Falla cerrada: sin proveedor, sin secreto, sin token, respuesta no exitosa o
 * red caída, verify() devuelve false; nunca confirma por error (nunca deja pasar
 * en silencio). Cuando no hay proveedor, enabled() es false y el envío no se
 * bloquea por captcha: el abuso lo contiene el límite por IP del controlador.
 */
final class HttpCaptchaVerifier implements CaptchaVerifier
{
    /** Ubicación del secreto del captcha en la Bóveda (kind permitido + nombre fijo). */
    private const SECRET_KIND = 'other';
    private const SECRET_NAME = 'captcha';

    /** Endpoints de verificación por proveedor. */
    private const ENDPOINTS = [
        'turnstile' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
        'hcaptcha' => 'https://api.hcaptcha.com/siteverify',
        'recaptcha' => 'https://www.google.com/recaptcha/api/siteverify',
    ];

    public function __construct(
        private readonly SettingsReader $settings,
        private readonly SecretStore $secrets,
        private readonly CurrentOrganization $organization,
    ) {}

    public function provider(): ?string
    {
        $provider = strtolower(trim((string) $this->settings->get('web_connector.captcha.provider', 'none')));

        return array_key_exists($provider, self::ENDPOINTS) ? $provider : null;
    }

    public function siteKey(): ?string
    {
        if ($this->provider() === null) {
            return null;
        }

        $key = trim((string) $this->settings->get('web_connector.captcha.site_key', ''));

        return $key !== '' ? $key : null;
    }

    public function enabled(): bool
    {
        return $this->provider() !== null && $this->secret() !== null;
    }

    public function verify(?string $token, string $visitorIp): bool
    {
        $provider = $this->provider();
        $secret = $this->secret();
        $token = $token !== null ? trim($token) : '';

        // Falla cerrada: sin proveedor, sin secreto o sin token no confirmamos.
        if ($provider === null || $secret === null || $token === '') {
            return false;
        }

        try {
            $response = Http::asForm()
                ->timeout(max(1, $this->settings->int('web_connector.captcha.timeout_seconds', 5)))
                ->post(self::ENDPOINTS[$provider], [
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => $visitorIp,
                ]);
        } catch (Throwable) {
            // Red caída o tiempo agotado: nunca pasa en silencio.
            return false;
        }

        return $response->successful() && $response->json('success') === true;
    }

    /** Clave secreta del proveedor para la organización actual, desde la Bóveda. */
    private function secret(): ?string
    {
        $organizationId = $this->organization->idOrNull();
        if ($organizationId === null) {
            return null;
        }

        try {
            $secret = $this->secrets->revealLatestByName($organizationId, self::SECRET_KIND, self::SECRET_NAME);
        } catch (Throwable) {
            return null;
        }

        return $secret !== null && $secret !== '' ? $secret : null;
    }
}
