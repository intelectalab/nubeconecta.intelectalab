<?php

declare(strict_types=1);

namespace App\Modules\Domains\Jobs;

use App\Modules\Customers\Models\Customer;
use App\Modules\Domains\Models\Domain;
use App\Modules\Notifications\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Aviso diario al cliente de dominios próximos a vencer: a 30, 15, 7 y 0 días de
 * `registry_expires_at`. Un correo por hito (dedupe por dominio+fecha+hito, así se
 * reinicia tras una renovación que mueve la fecha). Solo dominios activos con cliente
 * y correo. Best-effort: un fallo de correo no detiene el resto.
 */
final class SendDomainExpiryNotices implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    /** Hitos en días antes del vencimiento. */
    private const MILESTONES = [30, 15, 7, 0];

    public int $uniqueFor = 3600;

    public function handle(NotificationService $notifications): int
    {
        $today = Carbon::today();
        $sent = 0;

        foreach (self::MILESTONES as $days) {
            $target = $today->copy()->addDays($days)->toDateString();
            $domains = Domain::query()
                ->where('status', 'active')
                ->whereNotNull('customer_id')
                ->whereDate('registry_expires_at', $target)
                ->get();

            foreach ($domains as $domain) {
                $customer = Customer::query()->find($domain->customer_id);
                if ($customer === null || (string) $customer->email === '') {
                    continue;
                }
                try {
                    $notifications->send([
                        'template_code' => 'domain.expiry_notice',
                        'event' => 'domain.expiry_notice',
                        'recipient_address' => (string) $customer->email,
                        'customer_id' => $customer->id,
                        'locale' => $customer->locale ?? 'es',
                        'entity_type' => 'domain',
                        'entity_id' => $domain->id,
                        'dedupe_key' => 'domain-expiry:'.$domain->id.':'.$target.':'.$days,
                        'variables' => [
                            'cliente' => (string) $customer->legal_name,
                            'dominio' => (string) $domain->name,
                            'vence' => Carbon::parse($domain->registry_expires_at)->format('d/m/Y'),
                            'cuando' => $days === 0 ? 'hoy' : "en {$days} dias",
                        ],
                    ]);
                    $sent++;
                } catch (\Throwable $e) {
                    Log::warning('No se pudo enviar el aviso de expiración de dominio', ['domain_id' => $domain->id, 'error' => $e->getMessage()]);
                }
            }
        }

        return $sent;
    }
}
