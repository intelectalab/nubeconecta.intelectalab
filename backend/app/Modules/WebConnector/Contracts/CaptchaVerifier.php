<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Contracts;

/**
 * Gancho del captcha de los formularios web y las consultas de dominio.
 * El proveedor y la clave pública se leen de ajustes (web_connector.captcha.*)
 * y la clave secreta vive en la Bóveda. enabled() en false significa que no hay
 * proveedor configurado: el envío no se bloquea por captcha (queda
 * captcha_verified_at NULL) y el abuso lo contiene el límite por IP. La
 * verificación falla cerrada: ante token ausente, respuesta no exitosa o red
 * caída, verify() devuelve false y nunca deja pasar en silencio (RN 548).
 */
interface CaptchaVerifier
{
    public function enabled(): bool;

    /** true si el token es válido para la IP del visitante. */
    public function verify(?string $token, string $visitorIp): bool;

    /** Proveedor configurado (turnstile|hcaptcha|recaptcha) o null si no hay. */
    public function provider(): ?string;

    /** Clave pública (site key) para el widget del cliente, o null si no hay. */
    public function siteKey(): ?string;
}
