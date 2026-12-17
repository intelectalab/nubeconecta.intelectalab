<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Invitación al PANEL administrativo (staff): enlace de un solo uso para que el
 * administrador del inquilino cree su contraseña y entre a su panel. A diferencia de
 * PortalLinkMail (clientes), el enlace apunta al panel, no al portal. Sin contraseñas
 * en el correo: solo el token firmado de un solo uso.
 */
final class PanelInvitationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $url,
        public readonly string $expiresIn,   // "72 horas"
        public readonly string $brand,
    ) {
        $this->onQueue('notifications');
        $this->afterCommit();
    }

    /** Enlace de activación en el panel (ruta por hash del SPA de administración). */
    public static function link(string $token): string
    {
        $base = rtrim((string) (config('hub.commercial.panel_url') ?: 'https://panel.nubeconecta.com/admin/'), '/');

        return $base.'/#activar?token='.urlencode($token);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Crea tu contraseña del panel de {$this->brand}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.panel-link', text: 'mail.panel-link-text', with: ['brand' => $this->brand]);
    }
}
