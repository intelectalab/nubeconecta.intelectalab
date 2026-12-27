<?php

declare(strict_types=1);

namespace App\Modules\Domains\Mail;

use App\Modules\Notifications\Services\TenantMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Correo de confirmación de una operación de dominio pedida desde el portal
 * (RN-DOM-002). Enlace de un solo uso que vence; sin datos sensibles. El transporte
 * sale por el SMTP del inquilino si lo tiene (D-46), si no por el mailer por defecto.
 */
final class DomainOperationConfirmMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    private const LABELS = [
        'contact_change' => 'cambio de contactos',
        'owner_change' => 'cambio de titular',
        'nameserver_change' => 'cambio de servidores DNS',
        'transfer_out' => 'transferencia de salida',
    ];

    public function __construct(
        public readonly string $organizationId,
        public readonly string $domainName,
        public readonly string $operationType,
        public readonly string $recipientName,
        public readonly string $url,
        public readonly int $expiresInHours,
    ) {
        $this->onQueue('notifications');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Confirma la operación en tu dominio {$this->domainName}");
    }

    public function content(): Content
    {
        $label = self::LABELS[$this->operationType] ?? 'operación';
        $brand = (string) config('hub.portal.brand');
        $esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $html = '<div style="font-family:system-ui,Segoe UI,Arial,sans-serif;max-width:520px;margin:auto">'
            .'<p>Hola '.$esc($this->recipientName).',</p>'
            .'<p>Se solicitó un <b>'.$esc($label).'</b> para tu dominio <b>'.$esc($this->domainName).'</b>. '
            .'Para que podamos tramitarlo necesitamos tu confirmación.</p>'
            .'<p style="margin:24px 0"><a href="'.$esc($this->url).'" '
            .'style="background:#2563eb;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;display:inline-block">'
            .'Confirmar la operación</a></p>'
            .'<p style="color:#555;font-size:13px">El enlace vence en '.$this->expiresInHours.' horas y solo sirve una vez. '
            .'Si no reconoces esta solicitud, ignora este mensaje y la operación no se realizará.</p>'
            .'<p style="color:#888;font-size:12px">'.$esc($brand).'</p>'
            .'</div>';

        return new Content(htmlString: $html);
    }

    public function send($mailer)
    {
        $tenantMailer = app(TenantMailer::class)->forOrganization($this->organizationId);
        if ($tenantMailer !== null) {
            $mailer = $tenantMailer;
        }

        return parent::send($mailer);
    }
}
