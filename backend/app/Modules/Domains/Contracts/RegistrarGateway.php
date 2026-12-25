<?php

declare(strict_types=1);

namespace App\Modules\Domains\Contracts;

/**
 * Pasarela hacia un registrador de dominios (Namecheap, NameSilo, …). Sigue el
 * patrón de los demás conectores del sistema: toda operación devuelve un arreglo
 * con `ok` y NUNCA lanza por fallos de red o de la API; el llamador decide qué
 * hacer con `ok=false` (crear tarea asistida, alerta, etc.).
 *
 * Las CREDENCIALES llegan por parámetro desde la Bóveda en el momento de la
 * llamada (docs/08, "Reglas comunes"); nunca se guardan en `.env`, `config/` ni
 * `settings`, y nunca se registran ni se devuelven en `raw`/`error`.
 *
 * Capacidades: `capabilities()` dice qué operaciones admite ESTE registrador; el
 * caso de uso la consulta antes de llamar y, si falta, resuelve en modo manual
 * (docs/08). `renew`/`setNameservers` llevan clave de idempotencia (docs/00 §10).
 */
interface RegistrarGateway
{
    /** Identificador del registrador ('namecheap', 'namesilo', 'polodomains', …). */
    public function provider(): string;

    /** True solo si trae todas las credenciales necesarias (no hace red). */
    public function isConfigured(): bool;

    /**
     * Operaciones que este conector admite, de la lista cerrada:
     * 'check', 'list', 'get', 'register', 'transfer_in', 'renew', 'nameservers', 'lock'.
     *
     * @return list<string>
     */
    public function capabilities(): array;

    /**
     * Disponibilidad para el carrito / [hub_buscar_dominio] / [hub_whois]: sin
     * respuesta del registrador el estado es desconocido, NUNCA "disponible".
     *
     * @return array{ok: bool, available?: bool, premium?: bool, raw?: array<string, mixed>, error?: string}
     */
    public function checkAvailability(string $domain): array;

    /**
     * Dominios de la cuenta con su vencimiento real y bloqueo.
     *
     * @return array{ok: bool, domains?: list<array{name: string, expires_at: ?string, locked: ?bool}>, raw?: array<string, mixed>, error?: string}
     */
    public function listDomains(): array;

    /**
     * @return array{ok: bool, name?: string, expires_at?: ?string, locked?: ?bool, nameservers?: list<string>, raw?: array<string, mixed>, error?: string}
     */
    public function getDomain(string $domain): array;

    /**
     * Registro de un dominio nuevo: es una COMPRA real. `no_reply = true` significa que no se sabe si
     * se completó (sin red o respuesta ilegible) y hay que comprobarlo antes de repetir. `warning`:
     * se registró, pero algo requiere revisión.
     *
     * @param  array{name: string, company?: ?string, email: string, phone: string, address: array{line1: string, city: string, state: string, postal_code: string, country: string}}  $registrant  teléfono como +51.999888777
     * @param  list<string>  $nameservers  vacío: los del registrador
     * @return array{ok: bool, expires_at?: ?string, no_reply?: bool, warning?: string, error?: string}
     */
    public function register(string $domain, int $years, array $registrant, array $nameservers, string $idempotencyKey): array;

    /**
     * Traslado hacia nuestra cuenta: es una COMPRA real (incluye un año). Con `no_reply = true` no se
     * sabe si la orden entró: no se repite sin comprobarlo. El código nunca se registra ni se devuelve.
     *
     * @return array{ok: bool, transfer_id?: string, no_reply?: bool, error?: string}
     */
    public function transferIn(string $domain, string $authCode, string $idempotencyKey): array;

    /** @return array{ok: bool, status?: 'pending'|'completed'|'failed', message?: string, error?: string} */
    public function transferStatus(string $domain, string $transferId): array;

    /**
     * Renovación: idempotente por `idempotencyKey` (el llamador consulta la fecha
     * antes de reintentar; renovar es una operación facturable).
     *
     * @return array{ok: bool, expires_at?: ?string, raw?: array<string, mixed>, error?: string}
     */
    public function renew(string $domain, int $years, string $idempotencyKey): array;

    /**
     * @param  list<string>  $nameservers
     * @return array{ok: bool, raw?: array<string, mixed>, error?: string}
     */
    public function setNameservers(string $domain, array $nameservers, string $idempotencyKey): array;

    /** @return array{ok: bool, raw?: array<string, mixed>, error?: string} */
    public function setLock(string $domain, bool $locked): array;
}
