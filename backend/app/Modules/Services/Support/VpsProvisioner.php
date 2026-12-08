<?php

declare(strict_types=1);

namespace App\Modules\Services\Support;

use App\Modules\Catalog\Models\VpsPlanSpec;
use App\Modules\Inventory\Contracts\VpsGateway;
use App\Modules\Services\Contracts\ServiceProvisioner;
use App\Modules\Services\Jobs\SyncVpsInstance;
use App\Modules\Services\Models\Service;
use App\Modules\Vault\Services\VaultService;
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

    public function __construct(private readonly VpsGateway $vps, private readonly VaultService $vault) {}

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

        $short = substr((string) $service->id, 0, 8);
        $user = (string) config('hub.provisioning.vps.contabo.default_user', 'root');

        // La clave root la generamos nosotros: va como secret en Contabo (referenciado por id)
        // y como copia cifrada en la Bóveda para entregarla al cliente al quedar listo.
        $rootPassword = $this->generatePassword();
        $secret = $this->vps->createSecret('nc-vps-'.$short, 'password', $rootPassword);
        if (! ($secret['ok'] ?? false) || ! isset($secret['secret_id'])) {
            return $this->failed('No se pudo crear la credencial del VPS en Contabo: '.($secret['error'] ?? 'error desconocido'));
        }
        $contaboSecretId = (int) $secret['secret_id'];

        $result = $this->vps->createInstance([
            'productId' => trim((string) $spec->provider_plan_ref),
            'imageId' => $imageId,
            'region' => (string) config('hub.provisioning.vps.contabo.default_region', 'EU'),
            'period' => (int) config('hub.provisioning.vps.contabo.default_period', 1),
            'displayName' => 'nc-'.$short,
            'defaultUser' => $user,
            'rootPassword' => $contaboSecretId,
        ]);
        if (! $result['ok'] || trim((string) ($result['external_id'] ?? '')) === '') {
            return $this->failed('Contabo rechazó la creación del VPS: '.($result['error'] ?? 'error desconocido'));
        }
        $instanceId = (string) $result['external_id'];

        // Copia cifrada de la clave en la Bóveda (owner = este servicio) para entregarla al cliente.
        $vaultSecret = $this->vault->create([
            'kind' => 'ssh',
            'name' => 'Acceso VPS '.(($service->code ?? '') ?: $short),
            'owner_type' => 'service',
            'owner_id' => $service->id,
            'customer_id' => $service->customer_id,
            'username' => $user,
            'metadata' => ['provider' => 'contabo', 'instance_id' => $instanceId, 'contabo_secret_id' => $contaboSecretId],
        ], $rootPassword);
        unset($rootPassword);

        $service->forceFill(['custom' => array_merge($custom, [
            'vps_instance_id' => $instanceId,
            'vps_contabo_secret_id' => $contaboSecretId,
            'vps_vault_secret_id' => $vaultSecret->id,
            'vps_user' => $user,
            'vps_status' => 'provisioning',
        ])])->save();

        // El VPS nace en "provisioning": un job sondea hasta tener IP, guarda la IP en la Bóveda,
        // marca el servicio listo y envía al cliente el correo de bienvenida con sus accesos.
        SyncVpsInstance::dispatch((string) $service->organization_id, (string) $service->id)->delay(now()->addSeconds(60));

        return $this->ok($instanceId, "VPS pedido a Contabo (instancia {$instanceId}); se está aprovisionando y las credenciales se entregarán al quedar listo.");
    }

    /** 24 caracteres con mayúscula, minúscula, dígito y símbolo seguro (cumple el regex de complejidad de Contabo). */
    private function generatePassword(): string
    {
        $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!#%*+-_='];
        $all = implode('', $sets);
        $chars = array_map(fn (string $s) => $s[random_int(0, strlen($s) - 1)], $sets);
        while (count($chars) < 24) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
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
