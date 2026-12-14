<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Mail\CompanyInboxMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envía un aviso por correo a la bandeja de la empresa (config hub.support.company_inbox)
 * cuando un cliente genera una entrada hacia la empresa (queja, ticket nuevo, respuesta
 * del cliente). Es aditivo y best-effort: si no hay buzón configurado no hace nada, y
 * cualquier fallo se registra y se traga para no afectar la acción principal.
 *
 * "Por el momento" es un único buzón global; a futuro podría resolverse por marca/inquilino.
 */
final class CompanyInboxNotifier
{
    /**
     * @param  list<string>  $lines  líneas de detalle (texto plano; se escapan al render)
     */
    public function notify(string $subject, array $lines, ?string $replyTo = null): void
    {
        $inbox = trim((string) config('hub.support.company_inbox', ''));
        if ($inbox === '') {
            return;
        }

        try {
            Mail::to($inbox)->queue(new CompanyInboxMail(
                mb_substr(trim($subject), 0, 200),
                $this->html($subject, $lines),
                $replyTo !== null && $replyTo !== '' ? $replyTo : null,
            ));
        } catch (Throwable $e) {
            try {
                Log::warning('No se pudo encolar el aviso a la bandeja de la empresa.', ['error' => $e->getMessage()]);
            } catch (Throwable) { /* logging no disponible */ }
        }
    }

    /**
     * @param  list<string>  $lines
     */
    private function html(string $title, array $lines): string
    {
        $rows = array_map(static fn (string $line): string => '<p style="margin:0 0 8px;line-height:1.5">'.e($line).'</p>', $lines);

        return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#052a51;max-width:640px">'
            .'<h2 style="color:#0056b2;font-size:18px;margin:0 0 14px">'.e($title).'</h2>'
            .implode('', $rows)
            .'<p style="margin:18px 0 0;color:#8696a7;font-size:12px">NubeConecta · aviso interno automático. Responde a este correo para contestar al cliente.</p>'
            .'</div>';
    }
}
