<?php

declare(strict_types=1);

namespace App\Shared\Mail;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Throwable;

/**
 * Conector de correo saliente por SMTP (Elastic Email) para "Servicios externos".
 * Prueba las credenciales con una conexión real (EHLO + STARTTLS + AUTH) SIN enviar
 * ningún correo. Las credenciales cargadas en la Bóveda sustituyen a
 * MAIL_USERNAME / MAIL_PASSWORD del .env; host, puerto y cifrado siguen en .env.
 */
final class ElasticEmailConnector
{
    /** @param array<string, mixed> $config mail.mailers.smtp (host, port, username, password, scheme, local_domain) */
    public function __construct(private readonly array $config) {}

    public static function fromMailConfig(): self
    {
        return new self((array) config('mail.mailers.smtp', []));
    }

    /**
     * Igual que fromMailConfig() pero con el usuario/clave de la Bóveda
     * sobrescribiendo los del .env (solo esas dos llaves).
     *
     * @param array<string, mixed> $credentials
     */
    public static function withCredentials(array $credentials): self
    {
        $config = (array) config('mail.mailers.smtp', []);
        foreach (['username', 'password'] as $key) {
            if (! empty($credentials[$key])) {
                $config[$key] = (string) $credentials[$key];
            }
        }

        return new self($config);
    }

    /**
     * Prueba de conexión (no envía correo): abre el SMTP y autentica.
     *
     * @return array{ok: bool, version?: ?string, capabilities?: list<string>, count?: ?int, error?: string}
     */
    public function testConnection(): array
    {
        $host = trim((string) ($this->config['host'] ?? ''));
        $username = trim((string) ($this->config['username'] ?? ''));
        $password = trim((string) ($this->config['password'] ?? ''));
        if ($host === '' || $username === '' || $password === '') {
            return ['ok' => false, 'error' => 'Faltan host, usuario y/o contraseña SMTP.'];
        }

        $port = (int) ($this->config['port'] ?? 587);
        $scheme = strtolower(trim((string) ($this->config['scheme'] ?? '')));
        $tls = ($scheme === 'smtps' || $port === 465) ? true : null; // null = STARTTLS automático

        $transport = new EsmtpTransport($host, $port, $tls);
        $transport->setUsername($username);
        $transport->setPassword($password);
        if (($domain = trim((string) ($this->config['local_domain'] ?? ''))) !== '') {
            $transport->setLocalDomain($domain);
        }

        try {
            $transport->start();
            $transport->stop();
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'No se pudo autenticar en el servidor SMTP.'];
        }

        return ['ok' => true, 'version' => $host, 'capabilities' => ['correo'], 'count' => null];
    }
}
