<?php

declare(strict_types=1);

namespace App\Modules\Services\Support;

use App\Modules\Catalog\Models\VpsPlanSpec;
use App\Modules\Inventory\Contracts\VpsGateway;
use App\Modules\Services\Contracts\ServiceProvisioner;
use App\Modules\Services\Models\Service;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pide la instancia VPS a Contabo (FASE 1: solo creación; es una compra real).
 * Nunca lanza: cualquier fallo se devuelve como status=failed con un mensaje
 * apto para el personal (la activación lo muestra como provisioning_failed).
 */
final class VpsProvisioner implements ServiceProvisioner
{
    private const CONNECTOR = 'contabo';

    public function __construct(private readonly VpsGateway $vps) {}

    public function provision(Service $service): array
    {
        try {
            return $this->run($service);
        } catch (Throwable $e) {
            Log::error('vps.provision_failed', ['service_id' => $service->id, 'exception' => $e::class]);

            return $this->failed('Error inesperado al crear el VPS; revise el registro del sistema.');
        }
    }

    /** @return array{status: 'succeeded'|'failed', connector: ?string, external_id: ?string, message: string} */
    private function run(Service $service): array
    {
        $custom = (array) $service->custom;

        // Idempotencia: si ya se pidió una instancia para este servicio, no se compra otra.
        $existing = trim((string) ($custom['vps_instance_id'] ?? ''));
        if ($existing !== '') {
            return $this->ok($existing, "La instancia VPS {$existing} ya existía para este servicio.");
        }

        $spec = $service->product_id === null ? null : VpsPlanSpec::query()->where('product_id', $service->product_id)->first();
        if ($spec === null || trim((string) $spec->provider_plan_ref) === '') {
            return $this->failed('El producto no tiene una ficha VPS con plan de proveedor (Contabo).');
        }

        // El checkout guarda en custom.os el imageId de Contabo elegido; si no, el predeterminado de config.
        $imageId = trim((string) ($custom['os'] ?? ''));
        if ($imageId === '') {
            $imageId = trim((string) config('hub.provisioning.vps.contabo.default_image', ''));
        }
        if ($imageId === '') {
            return $this->failed('No se eligió un sistema operativo (imagen) para el VPS.');
        }

        $result = $this->vps->createInstance([
            'productId' => trim((string) $spec->provider_plan_ref),
            'imageId' => $imageId,
            'region' => (string) config('hub.provisioning.vps.contabo.default_region', 'EU'),
            'period' => (int) config('hub.provisioning.vps.contabo.default_period', 1),
            'displayName' => 'nc-'.substr((string) $service->id, 0, 8),
            'defaultUser' => (string) config('hub.provisioning.vps.contabo.default_user', 'root'),
            // FASE 2: rootPassword (int) y sshKeys (int[]) son secretId de la API de Secrets de Contabo:
            // hay que crear primero el secret en Contabo y pasar su id; aquí NO se envían todavía.
        ]);
        if (! $result['ok'] || trim((string) ($result['external_id'] ?? '')) === '') {
            return $this->failed('Contabo rechazó la creación del VPS: '.($result['error'] ?? 'error desconocido'));
        }

        $instanceId = (string) $result['external_id'];
        $service->forceFill(['custom' => array_merge($custom, ['vps_instance_id' => $instanceId])])->save();

        // FASE 2: consultar con getInstance hasta status='running' y ipv4 presente (nace en "provisioning") y guardar las
        // credenciales root en la Bóveda (Vault); mostrarlas al cliente en "Acceso al servicio" del portal.

        return $this->ok($instanceId, "VPS pedido a Contabo (instancia {$instanceId}); se está aprovisionando.");
    }

    /** @return array{status: 'succeeded', connector: string, external_id: ?string, message: string} */
    private function ok(?string $externalId, string $message): array
    {
        return ['status' => 'succeeded', 'connector' => self::CONNECTOR, 'external_id' => $externalId, 'message' => $message];
    }

    /** @return array{status: 'failed', connector: string, external_id: null, message: string} */
    private function failed(string $message): array
    {
        return ['status' => 'failed', 'connector' => self::CONNECTOR, 'external_id' => null, 'message' => $message];
    }
}
