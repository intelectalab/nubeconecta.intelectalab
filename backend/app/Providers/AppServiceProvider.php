<?php

namespace App\Providers;

use App\Modules\Identity\Auth\TenantUserProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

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
    }
}
