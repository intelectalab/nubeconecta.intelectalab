<?php

declare(strict_types=1);

namespace App\Modules\Tenancy;

use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Tenancy\Console\CreateWebTokenCommand;
use App\Modules\Tenancy\Console\ExpireSubscriptionsCommand;
use App\Modules\Tenancy\Listeners\ActivateTenantOnInvoicePaid;
use App\Modules\Tenancy\Events\TenantCancelled;
use App\Modules\Tenancy\Listeners\ExportTenantDataOnCancel;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Modules\Tenancy\Services\TenantSignupService;
use App\Modules\Tenancy\Services\TenantSupportTicketService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantProvisioner::class);
        $this->app->scoped(TenantSignupService::class);
        $this->app->scoped(\App\Modules\Tenancy\Services\TenantBillingService::class);
        // Verificación de dominios propios del inquilino: DNS real por defecto (sustituible en pruebas).
        $this->app->bind(\App\Modules\Tenancy\Support\DnsResolver::class, \App\Modules\Tenancy\Support\SystemDnsResolver::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ExpireSubscriptionsCommand::class, \App\Modules\Tenancy\Console\ComputeTenantUsageCommand::class, CreateWebTokenCommand::class]);
        }

        $this->loadViewsFrom(__DIR__.'/resources/views', 'tenancy');

        // Cobro SaaS (Fase 2): al pagarse la factura de la suscripción, se activa el inquilino.
        Event::listen(InvoicePaid::class, ActivateTenantOnInvoicePaid::class);

        // Aviso de consumo al cruzar el umbral del plan (RN-TEN-011).
        Event::listen(\App\Modules\Tenancy\Events\TenantUsageWarning::class, \App\Modules\Tenancy\Listeners\NotifyTenantUsageWarning::class);

        // Al cancelarse una cuenta se exportan sus datos (RN-TEN-010, Tramo 3).
        Event::listen(TenantCancelled::class, ExportTenantDataOnCancel::class);

        // Al cerrarse una cuenta, sus tickets de soporte abiertos se cierran (RN-TEN-021).
        TenantAccount::updated(function (TenantAccount $account): void {
            if ($account->wasChanged('status') && $account->status === 'closed') {
                app(TenantSupportTicketService::class)->closeOpenTicketsForClosedAccount($account);
            }
        });

        // Registro de inquilinos desde la web comercial: límite estricto por IP.
        RateLimiter::for('tenancy-signup', fn (Request $request) => Limit::perMinute(10)->by('tenancy-signup:'.$request->ip()));

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(__DIR__.'/routes/api.php');
        }
    }
}
