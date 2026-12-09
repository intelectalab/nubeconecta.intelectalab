<?php

declare(strict_types=1);

namespace App\Modules\Services\Listeners;

use App\Modules\Customers\Models\Customer;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Services\Events\ServiceActivated;
use App\Modules\Services\Events\ServiceCancelled;
use App\Modules\Services\Events\ServiceReactivated;
use App\Modules\Services\Events\ServiceSuspended;
use App\Modules\Services\Models\Service;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Avisa al cliente por correo cuando cambia el estado de su servicio: activado,
 * suspendido, reactivado o dado de baja. Un solo listener para los cuatro eventos
 * (misma carga: org, service, customer). La activación de un VPS se omite porque
 * ya recibe service.access_ready con sus datos de conexión. Best-effort: un fallo
 * de correo no rompe la transición (eventos after-commit). Dedupe por estado+versión.
 */
final class SendServiceStatusNotice implements ShouldQueue
{
    use InteractsWithQueue;

    /** Evento → [código de plantilla]. */
    private const TEMPLATES = [
        ServiceActivated::class => 'service.activated',
        ServiceSuspended::class => 'service.suspended',
        ServiceReactivated::class => 'service.reactivated',
        ServiceCancelled::class => 'service.cancelled',
    ];

    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly NotificationService $notifications,
    ) {}

    public function handle(ServiceActivated|ServiceSuspended|ServiceReactivated|ServiceCancelled $event): void
    {
        $template = self::TEMPLATES[$event::class] ?? null;
        if ($template === null) {
            return;
        }
        $this->organization->set($event->organizationId);

        $service = Service::query()->find($event->serviceId);
        if ($service === null) {
            return;
        }
        // La activación de un VPS ya se comunica con service.access_ready (IP + guía).
        if ($event instanceof ServiceActivated && ! empty(((array) $service->custom)['vps_instance_id'])) {
            return;
        }
        $customer = Customer::query()->find($event->customerId);
        if ($customer === null || (string) $customer->email === '') {
            return;
        }

        try {
            $this->notifications->send([
                'template_code' => $template,
                'event' => $template,
                'recipient_address' => (string) $customer->email,
                'customer_id' => $customer->id,
                'brand_id' => $service->brand_id,
                'locale' => $customer->locale ?? 'es',
                'entity_type' => 'service',
                'entity_id' => $service->id,
                'dedupe_key' => $template.':'.$service->id.':'.$service->version,
                'variables' => [
                    'cliente' => (string) $customer->legal_name,
                    'servicio' => (string) ($service->label ?: $service->code),
                    'fecha' => now()->format('d/m/Y'),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo enviar el aviso de estado de servicio', ['service_id' => $service->id, 'template' => $template, 'error' => $e->getMessage()]);
        }
    }
}
