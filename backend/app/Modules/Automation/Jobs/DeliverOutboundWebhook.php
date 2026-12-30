<?php

declare(strict_types=1);

namespace App\Modules\Automation\Jobs;

use App\Modules\Automation\Models\OutboundWebhookDelivery;
use App\Modules\Automation\Models\WebhookEndpoint;
use App\Modules\Vault\Contracts\SigningSecretStore;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Entrega un evento a un webhook saliente: firma el cuerpo con HMAC-SHA256 (secreto en
 * la bóveda), hace POST y registra el intento en `outbound_webhook_deliveries`. Si falla,
 * reintenta con espera creciente hasta el máximo del ajuste. Un intento por fila
 * (UNIQUE endpoint+event+attempt): reencolar no duplica entregas.
 */
final class DeliverOutboundWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @param array<string, mixed> $envelope */
    public function __construct(
        public readonly string $endpointId,
        public readonly string $organizationId,
        public readonly string $eventId,
        public readonly string $eventType,
        public readonly array $envelope,
        public readonly int $attempt = 1,
    ) {
        $this->onQueue('webhooks');
    }

    public function handle(SigningSecretStore $secrets, CurrentOrganization $organization, SettingsReader $settings): void
    {
        $organization->set($this->organizationId);

        $endpoint = WebhookEndpoint::query()->withoutGlobalScopes()
            ->where('organization_id', $this->organizationId)
            ->whereKey($this->endpointId)
            ->first();
        if ($endpoint === null || ! $endpoint->is_active || $endpoint->url === null) {
            return;
        }

        // Si ya se entregó este evento a este endpoint, no reintentar.
        $alreadyDone = OutboundWebhookDelivery::query()->withoutGlobalScopes()
            ->where('webhook_endpoint_id', $this->endpointId)
            ->where('event_id', $this->eventId)
            ->where('status', 'succeeded')
            ->exists();
        if ($alreadyDone) {
            return;
        }

        $body = json_encode($this->envelope, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers = [
            'Content-Type' => 'application/json',
            'User-Agent' => 'HubWebhooks/1',
            'X-Hub-Event' => $this->eventType,
            'X-Hub-Delivery' => $this->eventId,
            'X-Hub-Attempt' => (string) $this->attempt,
        ];
        if ($endpoint->secret_id !== null) {
            $headers['X-Hub-Signature-256'] = 'sha256='.hash_hmac('sha256', $body, $secrets->revealSigningSecret($endpoint->secret_id));
        }

        $delivery = OutboundWebhookDelivery::query()->withoutGlobalScopes()->firstOrNew([
            'webhook_endpoint_id' => $this->endpointId,
            'event_id' => $this->eventId,
            'attempt' => $this->attempt,
        ]);
        $delivery->forceFill([
            'organization_id' => $this->organizationId,
            'event_type' => $this->eventType,
            'payload' => $this->envelope,
            'status' => 'pending',
            'next_retry_at' => null,
        ])->save();

        $timeout = max(1, $settings->int('automation.webhooks.timeout_seconds', 10));

        try {
            // SSRF: validar el destino (rechaza IP privada/local/metadatos; falla cerrada si
            // no resuelve) y fijar la conexión a la IP verificada, sin seguir redirecciones
            // (una URL pública podría redirigir a un host interno). Mismo patrón que
            // WebConnector\Services\CacheInvalidator.
            $guard = app(\App\Shared\Http\OutboundUrlGuard::class);
            $pins = $guard->pins($endpoint->url, $guard->check($endpoint->url));
            $response = Http::withHeaders($headers)->timeout($timeout)
                ->withOptions(['allow_redirects' => false] + ($pins !== [] ? ['curl' => [CURLOPT_RESOLVE => $pins]] : []))
                ->withBody($body, 'application/json')->post($endpoint->url);
            $ok = $response->successful();
            $status = $response->status();
            $excerpt = Str::limit((string) $response->body(), 500, '');
        } catch (Throwable $e) {
            $ok = false;
            $status = null;
            $excerpt = Str::limit($e->getMessage(), 500, '');
        }

        if ($ok) {
            $delivery->forceFill(['status' => 'succeeded', 'response_status' => $status, 'response_excerpt' => $excerpt, 'delivered_at' => now()])->save();

            return;
        }

        $maxAttempts = max(1, $settings->int('automation.webhooks.max_attempts', 5));
        $willRetry = $this->attempt < $maxAttempts;
        $backoff = $willRetry ? max(1, $settings->int('automation.webhooks.backoff_seconds', 60)) * (2 ** ($this->attempt - 1)) : null;

        $delivery->forceFill([
            'status' => 'failed',
            'response_status' => $status,
            'response_excerpt' => $excerpt,
            'next_retry_at' => $willRetry ? now()->addSeconds($backoff) : null,
        ])->save();

        if ($willRetry) {
            self::dispatch($this->endpointId, $this->organizationId, $this->eventId, $this->eventType, $this->envelope, $this->attempt + 1)
                ->delay(now()->addSeconds($backoff));
        }
    }
}
