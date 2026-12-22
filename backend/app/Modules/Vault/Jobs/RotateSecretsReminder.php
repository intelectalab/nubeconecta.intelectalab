<?php

declare(strict_types=1);

namespace App\Modules\Vault\Jobs;

use App\Modules\Monitoring\Models\Alert;
use App\Modules\Monitoring\Services\AlertService;
use App\Modules\Vault\Models\Secret;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * RotateSecretsReminder (M-VLT): recorre los secretos de cada organización y, por su fecha
 * de rotación (`rotates_at`), abre una alerta de seguridad «rotar secreto» por cada uno que
 * ya venció su rotación (dedup por dedupe_key → idempotente), y la resuelve sola cuando el
 * secreto se rota (se mueve `rotates_at` al futuro) o deja de requerir rotación.
 *
 * No toca ni revela el valor cifrado: solo lee metadatos (nombre, tipo, fechas). La alerta
 * vive en el módulo Monitoring y ya tiene su pantalla en «Alertas».
 */
final class RotateSecretsReminder implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 3600;

    /** @return array{raised: int, resolved: int} */
    public function handle(CurrentOrganization $org, AlertService $alerts): array
    {
        $today = Carbon::today();
        $counts = ['raised' => 0, 'resolved' => 0];

        foreach (DB::table('organizations')->whereNull('deleted_at')->pluck('id') as $orgId) {
            $org->set((string) $orgId);

            Secret::query()->orderBy('id')
                ->chunkById(200, function (Collection $secrets) use ($today, $alerts, &$counts): void {
                    foreach ($secrets as $secret) {
                        $this->evaluate($secret, $today, $alerts, $counts);
                    }
                });
        }

        return $counts;
    }

    /**
     * @param  array{raised: int, resolved: int}  $counts
     */
    private function evaluate(Secret $secret, Carbon $today, AlertService $alerts, array &$counts): void
    {
        $dedupe = "vault-rotation:secret:{$secret->id}";
        $due = $secret->rotates_at !== null && $secret->rotates_at->lte($today);

        if (! $due) {
            $open = Alert::query()->where('dedupe_key', $dedupe)->where('status', '!=', 'resolved')->first();
            if ($open !== null) {
                $alerts->resolve($open, (int) $open->version, 'El secreto se rotó o ya no requiere rotación.');
                $counts['resolved']++;
            }

            return;
        }

        $already = Alert::query()->where('dedupe_key', $dedupe)->where('status', '!=', 'resolved')->exists();

        $alerts->raise([
            'type' => 'security',
            'severity' => 'medium',
            'title' => "Rotar secreto «{$secret->name}» ({$secret->kind})",
            'dedupe_key' => $dedupe,
            'source_type' => 'secret',
            'source_id' => (string) $secret->id,
            'customer_id' => $secret->customer_id,
            'detail' => [
                'name' => (string) $secret->name,
                'kind' => (string) $secret->kind,
                'rotates_at' => $secret->rotates_at?->toDateString(),
                'last_rotated_at' => $secret->last_rotated_at?->toIso8601String(),
                'days_overdue' => (int) $secret->rotates_at->diffInDays($today),
            ],
        ]);

        if (! $already) {
            $counts['raised']++;
        }
    }
}
