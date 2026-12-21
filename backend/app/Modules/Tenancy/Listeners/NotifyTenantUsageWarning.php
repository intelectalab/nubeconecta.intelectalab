<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Listeners;

use App\Modules\Notifications\Services\UserNotifier;
use App\Modules\Tenancy\Events\TenantUsageWarning;
use App\Shared\Settings\SettingsReader;

/**
 * RN-TEN-011: avisa en la campana al personal del inquilino con acceso a la suscripción
 * (`billing.invoice.view`, el mismo permiso de «Mi suscripción») cuando una métrica
 * llega al umbral o supera su límite. Aditivo: UserNotifier traga sus propios fallos.
 */
final class NotifyTenantUsageWarning
{
    private const LABEL = ['staff_users' => 'usuarios internos', 'customers' => 'clientes', 'services' => 'servicios', 'brands' => 'marcas'];

    public function __construct(private readonly UserNotifier $notifier, private readonly SettingsReader $settings) {}

    public function handle(TenantUsageWarning $e): void
    {
        $label = self::LABEL[$e->metric] ?? $e->metric;
        if ($e->overLimit) {
            $days = $this->settings->int('tenancy.usage.over_limit_grace_days', 7);
            $title = "Superaste el límite de {$label} de tu plan";
            $body = "Usas {$e->used} de {$e->limit}. Tienes {$days} días para subir de plan o sumar bloques; después no podrás crear más {$label}. Tus datos no se tocan.";
        } else {
            $title = "Estás cerca del límite de {$label} de tu plan";
            $body = "Usas {$e->used} de {$e->limit} ({$e->percent} %). Sube de plan o suma bloques antes de llegar al tope.";
        }

        $this->notifier->toPermission($e->tenantOrganizationId, 'billing.invoice.view', 'tenancy.usage_warning', $title, $body, '#mi-suscripcion');
    }
}
