<?php

declare(strict_types=1);

namespace App\Modules\Services\Jobs;

use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Modules\Services\Models\Service;
use App\Modules\Vault\Models\Secret;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sondea la instancia VPS en Contabo hasta que está `running` con IP. Entonces:
 * registra la IP en el servicio, lo marca listo, guarda la IP en la Bóveda y
 * envía al cliente el correo de bienvenida con sus accesos. Reintenta de forma
 * acotada mientras siga aprovisionándose. Nunca lanza.
 */
final class SyncVpsInstance implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const MAX_ATTEMPTS = 20;

    private const RETRY_SECONDS = 60;

    public function __construct(private readonly string $organizationId, private readonly string $serviceId) {}

    public function handle(OrgConnectorGateways $gateways, VaultService $vault, CurrentOrganization $organization, NotificationService $notifications): void
    {
        try {
            $organization->set($this->organizationId);
            $service = Service::query()->find($this->serviceId);
            if ($service === null) {
                return;
            }
            $custom = (array) $service->custom;
            $instanceId = trim((string) ($custom['vps_instance_id'] ?? ''));
            if ($instanceId === '' || ($custom['vps_status'] ?? null) === 'ready') {
                return;
            }

            // El sondeo usa la cuenta Contabo de la ORGANIZACIÓN del servicio (W1), no una global.
            $vps = $gateways->vpsForOrg($this->organizationId);
            if ($vps === null) {
                Log::warning('vps.sync_no_org_account', ['service_id' => $this->serviceId]);

                return;
            }

            $info = $vps->getInstance($instanceId);
            $ip = $info['ipv4'] ?? null;
            if (($info['ok'] ?? false) && ($info['status'] ?? '') === 'running' && is_string($ip) && $ip !== '') {
                $custom['vps_ip'] = $ip;
                $custom['vps_status'] = 'ready';
                $custom['access'] = [
                    'label' => 'Acceso a tu VPS',
                    'notes' => 'IP: '.$ip.' · usuario: '.($custom['vps_user'] ?? 'root').'. La contraseña se obtiene en tu portal.',
                ];
                $service->forceFill(['custom' => $custom])->save();

                $vaultSecretId = trim((string) ($custom['vps_vault_secret_id'] ?? ''));
                if ($vaultSecretId !== '' && ($secret = Secret::query()->find($vaultSecretId)) !== null) {
                    $vault->setHost($secret, $ip);
                }

                $this->sendWelcome($service, $custom, $ip, $notifications);

                return;
            }

            // Aún aprovisionando: reintento acotado.
            $attempts = (int) ($custom['vps_sync_attempts'] ?? 0) + 1;
            $custom['vps_sync_attempts'] = $attempts;
            if ($attempts >= self::MAX_ATTEMPTS) {
                $custom['vps_status'] = 'provision_timeout';
                $service->forceFill(['custom' => $custom])->save();
                Log::warning('vps.sync_timeout', ['service_id' => $service->id, 'instance_id' => $instanceId]);

                return;
            }
            $service->forceFill(['custom' => $custom])->save();
            self::dispatch($this->organizationId, $this->serviceId)->delay(now()->addSeconds(self::RETRY_SECONDS));
        } catch (Throwable $e) {
            Log::error('vps.sync_failed', ['service_id' => $this->serviceId, 'exception' => $e::class]);
        }
    }

    /** @param array<string, mixed> $custom */
    private function sendWelcome(Service $service, array $custom, string $ip, NotificationService $notifications): void
    {
        try {
            $email = (string) DB::table('contacts')->where('customer_id', $service->customer_id)->whereNull('deleted_at')
                ->whereNotNull('email')->orderByDesc('is_primary')->orderBy('created_at')->value('email');
            if ($email === '') {
                return;
            }
            $portalUrl = rtrim((string) (config('hub.billing.card_gateway.portal_url') ?: config('app.url')), '/');
            $notifications->send([
                'event' => 'service.access_ready',
                'template_code' => 'service.access_ready',
                'recipient_address' => $email,
                'customer_id' => $service->customer_id,
                'brand_id' => $service->brand_id,
                'entity_type' => 'service',
                'entity_id' => $service->id,
                'dedupe_key' => 'service_access_ready:'.$service->id,
                'variables' => [
                    'servicio' => $service->label ?? $service->code ?? 'tu servicio',
                    'ip' => $ip,
                    'usuario' => $custom['vps_user'] ?? 'root',
                    'portal_url' => $portalUrl,
                ],
            ]);
        } catch (Throwable $e) {
            // Best-effort: el correo no debe tumbar el aprovisionamiento ya completado.
            Log::warning('vps.welcome_email_failed', ['service_id' => $service->id, 'exception' => $e::class]);
        }
    }
}
