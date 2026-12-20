<?php

namespace App\Providers;

use App\Modules\Identity\Auth\TenantUserProvider;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Multitenancy Fase 1 (Opción A): resuelve al usuario del login/sesión sin
        // el filtro global por organización (el correo y el id son únicos en todo
        // el sistema). Ver App\Modules\Identity\Auth\TenantUserProvider.
        Auth::provider('eloquent-tenant', static fn ($app, array $config) => new TenantUserProvider($app['hash'], $config['model']));

        // Redirección global de correo (modo pruebas): si MAIL_ALWAYS_TO está
        // definido, TODOS los correos del sistema se envían solo a esa dirección
        // (ignora los destinatarios reales). Quitar la env para desactivarlo.
        if ($alwaysTo = config('mail.always_to')) {
            Mail::alwaysTo($alwaysTo);
        }

        // Correo saliente desde "Servicios externos": si el operador cargó las
        // credenciales SMTP en la Bóveda (conector elastic_email), sustituyen a
        // MAIL_USERNAME/MAIL_PASSWORD del .env. Perezoso: solo se lee la Bóveda
        // cuando se va a enviar correo (al resolver el gestor de correo), no en
        // cada arranque. Sin credenciales en la Bóveda, sigue el .env (sin corte).
        $this->app->afterResolving('mail.manager', function ($manager, $app): void {
            try {
                // Solo la cuenta de la ORGANIZACIÓN OPERADORA: el correo del sistema no debe
                // salir por el SMTP que haya cargado un inquilino (evita secuestro del envío).
                $operatorId = \Illuminate\Support\Facades\DB::table('organizations')->where('is_operator', true)->value('id');
                if ($operatorId === null) {
                    return;
                }
                $account = ProviderAccount::withoutGlobalScope('organization')
                    ->where('organization_id', $operatorId)
                    ->where('connector', 'elastic_email')
                    ->where('connector_enabled', true)
                    ->orderByDesc('last_tested_at')
                    ->first();
                if ($account === null) {
                    return;
                }
                $creds = $app->make(VaultService::class)->connectorCredentials('provider_account', (string) $account->id);
                if (is_array($creds) && ! empty($creds['username']) && ! empty($creds['password'])) {
                    config([
                        'mail.mailers.smtp.username' => (string) $creds['username'],
                        'mail.mailers.smtp.password' => (string) $creds['password'],
                    ]);
                }
            } catch (Throwable) {
                // Ante cualquier fallo (p. ej. BD no disponible), se usa el .env.
            }
        });
    }
}
