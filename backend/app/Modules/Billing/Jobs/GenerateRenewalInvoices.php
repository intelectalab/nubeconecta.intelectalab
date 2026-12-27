<?php

declare(strict_types=1);

namespace App\Modules\Billing\Jobs;

use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Services\Support\Cycle;
use App\Modules\Settings\Services\SettingsResolver;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * GenerateRenewalInvoices (M-BIL §9, RN-BIL-001/002): borrador por cada
 * suscripción `active` de servicio `active` cuya `next_invoice_date` cae dentro
 * de `billing.invoice_generation_days` (o el valor por ciclo de
 * `billing.invoice_generation_days_by_cycle`). Único mientras corre; cada
 * suscripción se bloquea y verifica dentro de su transacción.
 *
 * Recorre TODAS las organizaciones (SaaS multi-inquilino): fija cada una con
 * `runAs` (scope + GUC de RLS) y filtra las suscripciones por `organization_id`,
 * para que la renovación automática corra por inquilino y no solo para la operadora.
 */
final class GenerateRenewalInvoices implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 3600;

    /** @return int borradores creados */
    public function handle(InvoiceService $invoices, SettingsResolver $resolver, CurrentOrganization $organization): int
    {
        $created = 0;

        foreach (DB::table('organizations')->whereNull('deleted_at')->pluck('id') as $orgId) {
            $created += $organization->runAs(
                (string) $orgId,
                fn (): int => $this->generateForOrg((string) $orgId, $invoices, $resolver, new SettingsReader($organization)),
            );
        }

        return $created;
    }

    /** @return int borradores creados para una organización */
    private function generateForOrg(string $orgId, InvoiceService $invoices, SettingsResolver $resolver, SettingsReader $settings): int
    {
        $default = $settings->int('billing.invoice_generation_days', 30);
        $byCycle = (array) ($settings->get('billing.invoice_generation_days_by_cycle', []) ?? []);
        $max = max([$default, ...array_map('intval', array_values($byCycle))]);
        $today = now()->startOfDay();
        $created = 0;

        /** @var array<string, list<string>> $unified  cliente con fecha única => suscripciones elegibles debidas */
        $unified = [];
        /** @var array<string, list<string>> $cycleCache */
        $cycleCache = [];

        // Las suscripciones debidas de un cliente con fecha única se agrupan en UNA factura (RN-BIL-066);
        // las demás (otros modos o ciclo no elegible) mantienen una factura por suscripción.
        DB::table('subscriptions')->join('services', 'services.id', '=', 'subscriptions.service_id')
            ->join('customers', 'customers.id', '=', 'services.customer_id')
            ->where('subscriptions.organization_id', $orgId)
            ->where('subscriptions.status', 'active')->where('services.status', 'active')->whereNull('services.deleted_at')
            ->whereIn('subscriptions.cycle', array_keys(Cycle::MONTHS))
            ->where('subscriptions.next_invoice_date', '<=', $today->copy()->addDays($max)->toDateString())
            ->orderBy('subscriptions.next_invoice_date')->orderBy('subscriptions.id')
            ->select(['subscriptions.id', 'subscriptions.cycle', 'subscriptions.next_invoice_date', 'services.customer_id', 'customers.invoice_consolidation'])
            ->chunk(200, function ($rows) use ($invoices, $resolver, $byCycle, $default, $today, &$created, &$unified, &$cycleCache): void {
                foreach ($rows as $row) {
                    $days = isset($byCycle[$row->cycle]) ? (int) $byCycle[$row->cycle] : $default;
                    if ($row->next_invoice_date > $today->copy()->addDays($days)->toDateString()) {
                        continue;
                    }
                    if ($row->invoice_consolidation === 'unified_date') {
                        $cycles = $cycleCache[$row->customer_id] ??= array_values(array_filter((array) $resolver->get('billing.unified_date.cycles', ['customer' => $row->customer_id]), 'is_string'));
                        if (in_array($row->cycle, $cycles, true)) {
                            $unified[$row->customer_id][] = (string) $row->id;

                            continue; // se factura en el grupo, no por suscripción
                        }
                    }
                    $invoice = $invoices->draftRenewal((string) $row->id);
                    if ($invoice !== null) {
                        $created++;
                        $invoices->autoIssue($invoice);
                    }
                }
            });

        foreach ($unified as $customerId => $subscriptionIds) {
            $invoice = $invoices->draftUnifiedRenewal($customerId, $subscriptionIds);
            if ($invoice !== null) {
                $created++;
                $invoices->autoIssue($invoice);
            }
        }

        return $created;
    }
}
