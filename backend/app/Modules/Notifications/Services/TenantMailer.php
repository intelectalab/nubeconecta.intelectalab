<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Correo saliente POR INQUILINO (D-46). Un aviso dirigido a los clientes de un
 * inquilino debe salir por el SMTP del PROPIO inquilino (su cuenta `elastic_email`
 * en "Servicios externos", con las credenciales en su Bóveda), no por el de la
 * operadora. Así el correo del inquilino es suyo (entregabilidad y marca).
 *
 * Devuelve `null` para la organización OPERADORA y para un inquilino que todavía
 * no cargó su propia cuenta: en esos casos se usa el mailer por defecto, que ya
 * lleva el SMTP de la operadora (ver AppServiceProvider). El remitente (`from`) no
 * se decide aquí: lo pone la marca (`brands.email_from`) en NotificationMail.
 */
final class TenantMailer
{
    public function __construct(private readonly VaultService $vault) {}

    /** Mailer con el SMTP propio del inquilino, o null para la operadora / sin cuenta propia. */
    public function forOrganization(string $organizationId): ?Mailer
    {
        try {
            $isOperator = (bool) DB::table('organizations')->where('id', $organizationId)->value('is_operator');
            if ($isOperator) {
                return null;
            }
            $account = ProviderAccount::withoutGlobalScope('organization')
                ->where('organization_id', $organizationId)
                ->where('connector', 'elastic_email')
                ->where('connector_enabled', true)
                ->orderByDesc('last_tested_at')
                ->first();
            if ($account === null) {
                return null;
            }
            $creds = $this->vault->connectorCredentials('provider_account', (string) $account->id);
            if (! is_array($creds) || empty($creds['username']) || empty($creds['password'])) {
                return null;
            }

            // Mismo transporte/host que el SMTP configurado; solo cambian usuario y clave
            // (la cuenta del inquilino en el proveedor de correo).
            $config = (array) config('mail.mailers.smtp');
            $config['transport'] = $config['transport'] ?? 'smtp';
            $config['username'] = (string) $creds['username'];
            $config['password'] = (string) $creds['password'];
            config(['mail.mailers.hub_tenant' => $config]);
            Mail::purge('hub_tenant');

            return Mail::mailer('hub_tenant');
        } catch (Throwable) {
            // Ante cualquier fallo (BD/Bóveda no disponible), se usa el mailer por defecto.
            return null;
        }
    }
}
