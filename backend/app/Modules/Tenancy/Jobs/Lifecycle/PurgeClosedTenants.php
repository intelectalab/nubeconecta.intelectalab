<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs\Lifecycle;

use App\Modules\Tenancy\Models\TenantAccount;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\Platform;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * RN-TEN-010/012: borra los datos operativos de un inquilino `closed` pasada su fecha
 * `data_purge_after`. Idempotente: marca `data_purged_at` y no vuelve a tocar la cuenta.
 *
 * CONSERVADORA por diseño. Solo borra las tablas de `PURGE_TABLES` (datos claramente
 * operativos, sin vínculo con lo fiscal ni lo legal). NO borra jamás:
 *  - comprobantes electrónicos y todo lo que los sostiene: `invoices`, `invoice_items`,
 *    `einvoice_submissions`, `document_series`, `legal_entities`, `payments` y afines,
 *    `customers`, `orders`, `services`, `brands`;
 *  - hojas del Libro de Reclamaciones: `complaints`, `complaint_responses`,
 *    `complaint_deletions`, y los `tickets`/`wp_sites` a los que apuntan;
 *  - tablas de solo inserción (`audit_events`, `secret_access_logs`, `setting_changes`, ...);
 *  - la bóveda (`secrets`: la referencian bitácoras de solo inserción), `users`, `files`.
 * D-38 (plazos legales de conservación) sigue ABIERTA: qué más debe conservarse o
 * anonimizarse (clientes, usuarios, adjuntos, secretos) lo decide el usuario, no este job.
 */
final class PurgeClosedTenants extends LifecycleJob
{
    /**
     * Tablas con `organization_id` que se vacían para la organización del inquilino, en
     * orden hijo → padre. Ninguna es referenciada por una tabla fuera de esta lista (lo
     * verifica una prueba contra pg_constraint). Ampliarla exige resolver D-38.
     */
    public const PURGE_TABLES = [
        'ticket_messages', 'ticket_links', 'satisfaction_surveys', 'time_entries',
        'task_checklist_items', 'task_dependencies',
        'kb_articles', 'kb_categories', 'blog_posts',
        'monitor_results', 'monitors',
        'web_form_submissions', 'web_form_fields', 'web_forms',
        'wp_site_tokens', 'wp_cache_invalidations',
        'mailing_list_members', 'mailing_lists',
        'whatsapp_messages', 'cart_items', 'user_notifications',
        'customer_notes', 'lead_activities', 'support_macros',
        'restore_requests', 'restore_tests', 'backup_runs', 'backup_policies',
    ];

    public function handle(AuditLogger $audit): int
    {
        return Platform::crossOrg(function () use ($audit): int {
            $due = $this->candidates()->where('status', 'closed')
                ->whereNull('data_purged_at')->whereNotNull('data_purge_after')
                ->where('data_purge_after', '<=', now()->toDateString())
                ->whereNotNull('tenant_organization_id')
                ->orderBy('id')->get();

            $done = 0;
            foreach ($due as $account) {
                try {
                    $this->purge($account, $audit);
                    $done++;
                } catch (Throwable $e) {
                    // Una cuenta con problemas no frena a las demás; se reintenta en la siguiente corrida.
                    Log::warning('tenancy.purge.failed', ['account' => $account->id, 'error' => $e->getMessage()]);
                }
            }

            return $done;
        });
    }

    private function purge(TenantAccount $account, AuditLogger $audit): void
    {
        DB::transaction(function () use ($account, $audit): void {
            $locked = TenantAccount::query()->withoutGlobalScope('organization')->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'closed' || $locked->data_purged_at !== null) {
                return;   // carrera con otra corrida
            }

            $deleted = [];
            foreach (self::PURGE_TABLES as $table) {
                $n = DB::table($table)->where('organization_id', $locked->tenant_organization_id)->delete();
                if ($n > 0) {
                    $deleted[$table] = $n;
                }
            }

            $locked->forceFill(['data_purged_at' => now()])->save();

            $audit->record(
                'tenant.data_purged', 'tenant_account', $locked->id, null,
                ['data_purged_at' => $locked->data_purged_at?->toIso8601String()],
                ['deleted' => $deleted, 'rows' => array_sum($deleted)],
                null, ['type' => 'system'], $locked->organization_id,
            );
        });
    }
}
