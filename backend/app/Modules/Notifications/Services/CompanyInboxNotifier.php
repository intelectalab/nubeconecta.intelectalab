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
                $this->plain($lines),
                $replyTo !== null && $replyTo !== '' ? $replyTo : null,
            ));
        } catch (Throwable $e) {
            try {
                Log::warning('No se pudo encolar el aviso a la bandeja de la empresa.', ['error' => $e->getMessage()]);
            } catch (Throwable) { /* logging no disponible */ }
        }
    }

    /**
     * Cuerpo en texto plano y sobrio (sin HTML ni estilos) para que Gmail lo trate
     * como aviso operativo (Principal) y no como "Promociones".
     *
     * @param  list<string>  $lines
     */
    private function plain(array $lines): string
    {
        return implode("\n", $lines)
            ."\n\n"
            .'— NubeConecta · aviso interno automático. Responde a este correo para contestarle al cliente.';
    }
}
