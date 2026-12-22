<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Mail\CompanyInboxMail;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envía un aviso interno por correo cuando un cliente genera una entrada hacia la empresa
 * (queja, ticket nuevo, respuesta del cliente, formulario web). Es aditivo y best-effort:
 * cualquier fallo se registra y se traga para no afectar la acción principal.
 *
 * AISLAMIENTO POR INQUILINO (D-46): el buzón destino se resuelve POR MARCA
 * (`brands.support_email`, o `email_from` como respaldo) y el aviso sale por el SMTP del
 * PROPIO inquilino (TenantMailer). Solo la organización operadora usa el buzón global
 * `hub.support.company_inbox`; un inquilino SIN buzón de marca NO cae a ese buzón global,
 * para que los datos de sus clientes nunca lleguen a la operadora.
 */
final class CompanyInboxNotifier
{
    public function __construct(
        private readonly CurrentOrganization $organization,
    ) {}

    /**
     * @param  list<string>  $lines  líneas de detalle (texto plano; se escapan al render)
     * @param  ?string  $brandId  marca del aviso: fija buzón y remitente del inquilino
     * @param  ?string  $organizationId  org del aviso (por defecto, la de la sesión)
     */
    public function notify(string $subject, array $lines, ?string $replyTo = null, ?string $brandId = null, ?string $organizationId = null): void
    {
        try {
            $orgId = $organizationId ?? $this->organization->id();
            [$inbox, $fromAddress, $fromName] = $this->resolveInbox($brandId, $orgId);
            if ($inbox === null) {
                return; // sin buzón del inquilino: no se filtra al buzón de la operadora
            }

            Mail::to($inbox)->queue(new CompanyInboxMail(
                mb_substr(trim($subject), 0, 200),
                $this->plain($lines),
                $replyTo !== null && $replyTo !== '' ? $replyTo : null,
                $fromAddress,
                $fromName,
                $orgId,
            ));
        } catch (Throwable $e) {
            try {
                Log::warning('No se pudo encolar el aviso a la bandeja de la empresa.', ['error' => $e->getMessage()]);
            } catch (Throwable) { /* logging no disponible */ }
        }
    }

    /**
     * Buzón destino y remitente del aviso interno. Prioriza el buzón de la marca; solo la
     * organización operadora (o un contexto sin org) cae al buzón global del sistema.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string}  [buzón, from, fromName]
     */
    private function resolveInbox(?string $brandId, ?string $orgId): array
    {
        $inbox = null;
        $fromAddress = null;
        $fromName = null;

        if ($brandId !== null && $orgId !== null) {
            $brand = DB::table('brands')->where('id', $brandId)->where('organization_id', $orgId)
                ->first(['support_email', 'email_from', 'email_from_name']);
            if ($brand !== null) {
                $support = trim((string) ($brand->support_email ?? ''));
                $from = trim((string) ($brand->email_from ?? ''));
                $name = trim((string) ($brand->email_from_name ?? ''));
                $inbox = $support !== '' ? $support : ($from !== '' ? $from : null);
                $fromAddress = $from !== '' ? $from : null;
                $fromName = $name !== '' ? $name : null;
            }
        }

        if ($inbox === null && ($orgId === null || $this->isOperator($orgId))) {
            $global = trim((string) config('hub.support.company_inbox', ''));
            $inbox = $global !== '' ? $global : null;
        }

        return [$inbox, $fromAddress, $fromName];
    }

    private function isOperator(string $orgId): bool
    {
        return (bool) DB::table('organizations')->where('id', $orgId)->value('is_operator');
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
