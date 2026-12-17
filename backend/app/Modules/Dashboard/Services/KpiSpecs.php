<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Services;

/**
 * Especificación declarativa de los indicadores que calcula ComputeKpiSnapshots (fase 1).
 * Cada entrada traduce la fórmula de database/seeds/kpis.json (docs/14) a un SELECT agregado:
 *
 *  - from:      tabla principal con alias `t` (más JOIN si la fórmula los exige).
 *  - where:     filtro de la fórmula. Marcadores: :inicio :fin :ahora (timestamptz), :inicio_d :fin_d :hoy (date),
 *               :window (dashboard.expiring_window_days), :followup_days (sales.lead.followup_alert_days).
 *  - value:     expresión agregada (conteo, suma, promedio, máximo) en la unidad del indicador.
 *  - num / den: partes de una razón; el valor es num / den * mult (mult = 100 en porcentajes).
 *  - currency:  columna de moneda; el indicador se calcula y guarda una fila por moneda.
 *  - stock:     foto del estado actual (no se puede reconstruir para periodos pasados).
 *  - derive:    indicador derivado de otro (code + factor).
 *  - compose:   indicador calculado a partir de otros (op en KpiSnapshotComputer::composed).
 *  - consolidated: el valor ya viene convertido a dashboard.consolidation_currency (a_moneda); se guarda en esa moneda.
 *  - dim:       [brand_id|owner_user_id => expresión]: una fila por valor de esa dimensión de kpi_snapshots.
 * Marcadores extra: :moneda (moneda de consolidación), :org (organización), :habil (fin de la ventana en días hábiles
 * de complaints.alert_days_before, vía BusinessCalendar).
 *
 * @phpstan-type Spec array{compose?: string, consolidated?: bool, dim?: array<string, string>, from?: string, where?: string, value?: string, num?: string, den?: string, mult?: int, currency?: string, stock?: bool, derive?: array{code: string, factor: int}}
 */
final class KpiSpecs
{
    private const OPEN = "('issued','partially_paid','overdue')";

    /**
     * a_moneda(): convierte un monto a la moneda de consolidación con el último tipo de cambio vigente a la fecha
     * del documento (exchange_rates, directo o inverso). Sin tipo de cambio devuelve NULL y el monto queda fuera
     * de la suma (no se inventa una tasa).
     */
    private static function fx(string $amount, string $currency, string $date): string
    {
        $rate = fn (string $base, string $quote, string $num): string => "(SELECT {$num} FROM exchange_rates er WHERE er.organization_id = :org AND er.base_currency = {$base} AND er.quote_currency = {$quote} AND er.rate_date <= {$date} ORDER BY er.rate_date DESC LIMIT 1)";

        return "ROUND({$amount} * CASE WHEN {$currency} = :moneda THEN 1 ELSE COALESCE("
            .$rate($currency, ':moneda', 'er.rate').', '.$rate(':moneda', $currency, '1 / er.rate').') END)';
    }

    /** Ingreso facturado y costo asignado por servicio en el periodo (insumo de FIN-07 a FIN-09). */
    private static function serviceMargin(bool $providerOnly): string
    {
        $rev = self::fx("(CASE WHEN i.type = 'credit_note' THEN -ii.subtotal_minor ELSE ii.subtotal_minor END)", 'ii.currency', 'i.issue_date');
        $cost = self::fx('ca.amount_minor', 'ca.cost_currency', 'c.period_month');
        $prov = $providerOnly ? ' AND c.provider_account_id IS NOT NULL' : '';

        return "(SELECT sv.organization_id, sv.id AS service_id,
            (SELECT SUM({$rev}) FROM invoice_items ii JOIN invoices i ON i.id = ii.invoice_id
              WHERE ii.service_id = sv.id AND ii.organization_id = sv.organization_id AND i.status NOT IN ('draft','void')
                AND i.issue_date BETWEEN :inicio_d AND :fin_d) AS rev,
            (SELECT SUM({$cost}) FROM cost_allocations ca JOIN costs c ON c.id = ca.cost_id
              WHERE ca.service_id = sv.id AND ca.organization_id = sv.organization_id
                AND c.period_month BETWEEN :inicio_d AND :fin_d{$prov}) AS cost
            FROM services sv) t";
    }

    /** @return array<string, Spec> */
    public static function all(): array
    {
        $months = "CASE t.cycle WHEN 'monthly' THEN 1 WHEN 'quarterly' THEN 3 WHEN 'semiannual' THEN 6 WHEN 'annual' THEN 12 WHEN 'biennial' THEN 24 ELSE 36 END";
        $open = self::OPEN;

        return [
            'KPI-COM-01' => [
                'from' => 'subscriptions t JOIN services s ON s.id = t.service_id',
                'where' => "t.status = 'active' AND t.starts_on <= :fin_d AND (t.ends_on IS NULL OR t.ends_on > :fin_d)",
                'value' => "COALESCE(SUM(ROUND(t.price_minor * t.quantity / ({$months}))), 0)",
                'currency' => 't.currency',
            ],
            'KPI-COM-02' => ['derive' => ['code' => 'KPI-COM-01', 'factor' => 12]],
            'KPI-COM-04' => [
                'from' => 'customers t JOIN services s ON s.customer_id = t.id',
                'where' => "t.status = 'active' AND t.deleted_at IS NULL AND s.status = 'active' AND s.activated_at <= :fin",
                'value' => 'COUNT(DISTINCT t.id)',
            ],
            'KPI-COM-05' => [
                'from' => 'customers t',
                'where' => '(SELECT MIN(s.activated_at) FROM services s WHERE s.customer_id = t.id) BETWEEN :inicio AND :fin',
                'value' => 'COUNT(*)',
            ],
            'KPI-COM-11' => [
                'from' => 'orders t',
                'where' => "t.status = 'active' AND t.activated_at BETWEEN :inicio AND :fin",
                'value' => 'COALESCE(SUM(t.total_minor), 0)',
                'currency' => 't.currency',
            ],
            'KPI-CRM-01' => [
                'from' => 'leads t',
                'where' => "t.status = 'open' AND t.deleted_at IS NULL AND t.currency IS NOT NULL",
                'value' => 'COALESCE(SUM(t.estimated_amount_minor), 0)',
                'currency' => 't.currency',
                'stock' => true,
            ],
            'KPI-CRM-02' => [
                'from' => 'leads t JOIN pipeline_stages ps ON ps.id = t.pipeline_stage_id',
                'where' => "t.status = 'open' AND t.deleted_at IS NULL AND t.currency IS NOT NULL",
                'value' => 'COALESCE(SUM(ROUND(t.estimated_amount_minor * COALESCE(ps.probability, 0) / 100.0)), 0)',
                'currency' => 't.currency',
                'stock' => true,
            ],
            'KPI-CRM-07' => [
                'from' => 'leads t',
                'where' => "t.status = 'open' AND t.deleted_at IS NULL AND (t.next_follow_up_at < :ahora OR (t.next_follow_up_at IS NULL AND COALESCE(t.last_activity_at, t.created_at) < :ahora - (:followup_days * interval '1 day')))",
                'value' => 'COUNT(*)',
                'stock' => true,
            ],
            'KPI-FIN-01' => [
                'from' => 'invoices t',
                'where' => "t.status NOT IN ('draft','void') AND t.issue_date BETWEEN :inicio_d AND :fin_d",
                'value' => "COALESCE(SUM(CASE WHEN t.type = 'credit_note' THEN -t.total_minor ELSE t.total_minor END), 0)",
                'currency' => 't.currency',
            ],
            'KPI-FIN-02' => [
                'from' => 'payment_allocations t JOIN payments p ON p.id = t.payment_id',
                'where' => "p.status = 'validated' AND p.validated_at BETWEEN :inicio AND :fin",
                'value' => 'COALESCE(SUM(t.amount_minor), 0)',
                'currency' => 'p.currency',
            ],
            'KPI-FIN-04' => [
                'from' => 'invoices t',
                'where' => "t.status = 'paid' AND t.paid_at BETWEEN :inicio AND :fin",
                'value' => 'AVG(t.paid_at::date - t.issue_date)',
            ],
            'KPI-FIN-05' => [
                'from' => 'invoices t',
                'where' => "t.status IN {$open}",
                'value' => 'COALESCE(SUM(t.balance_minor), 0)',
                'currency' => 't.currency',
                'stock' => true,
            ],
            'KPI-FIN-06' => [
                'from' => 'invoices t',
                'where' => "t.status IN {$open}",
                'num' => 'COALESCE(SUM(t.balance_minor) FILTER (WHERE t.due_date < :hoy), 0)',
                'den' => 'COALESCE(SUM(t.balance_minor), 0)',
                'mult' => 100,
                'currency' => 't.currency',
                'stock' => true,
            ],
            'KPI-COB-01' => [
                'from' => 'invoices t',
                'where' => "t.status IN ('issued','partially_paid') AND t.due_date BETWEEN :hoy AND :hoy + :window",
                'value' => 'COUNT(*)',
                'stock' => true,
            ],
            'KPI-COB-02' => [
                'from' => 'invoices t',
                'where' => "t.status = 'overdue'",
                'value' => 'COUNT(*)',
                'stock' => true,
            ],
            'KPI-COB-03' => [
                'from' => 'invoices t',
                'where' => "t.status = 'overdue'",
                'value' => 'COALESCE(SUM(t.balance_minor), 0)',
                'currency' => 't.currency',
                'stock' => true,
            ],
            'KPI-COB-04' => [
                'from' => 'payment_promises t',
                'where' => "t.status = 'kept' AND t.resolved_at BETWEEN :inicio AND :fin",
                'value' => 'COUNT(*)',
            ],
            'KPI-COB-05' => [
                'from' => 'payment_promises t',
                'where' => 't.resolved_at BETWEEN :inicio AND :fin',
                'num' => "COUNT(*) FILTER (WHERE t.status = 'kept')",
                'den' => "COUNT(*) FILTER (WHERE t.status IN ('kept','broken'))",
                'mult' => 100,
            ],
            'KPI-COB-06' => [
                'from' => 'payment_promises t',
                'where' => "t.status = 'broken' AND t.resolved_at BETWEEN :inicio AND :fin",
                'value' => 'COUNT(*)',
            ],
            'KPI-COB-09' => [
                'from' => 'payments t',
                'where' => "t.status = 'reported' AND t.proof_file_id IS NOT NULL",
                'value' => 'COUNT(*)',
                'stock' => true,
            ],
            'KPI-COB-10' => [
                'from' => 'payments t',
                'where' => "t.status = 'reported' AND t.proof_file_id IS NOT NULL",
                'value' => 'MAX(EXTRACT(EPOCH FROM (:ahora - t.created_at)) / 3600)',
                'stock' => true,
            ],
            'KPI-OPE-01' => [
                'from' => 'services t',
                'where' => "t.status = 'active' AND t.commercial_due_date BETWEEN :hoy AND :hoy + :window",
                'value' => 'COUNT(*)',
                'stock' => true,
            ],
            'KPI-OPE-03' => [
                'from' => 'domains t',
                'where' => "t.status = 'active' AND t.deleted_at IS NULL AND t.registry_expires_at BETWEEN :hoy AND :hoy + :window",
                'value' => 'COUNT(*)',
                'stock' => true,
            ],
            'KPI-OPE-04' => [
                'from' => 'hosting_nodes t',
                'where' => "t.status = 'active' AND t.disk_quota_mb > 0",
                'value' => 'MAX(t.disk_used_mb * 100.0 / t.disk_quota_mb)',
                'stock' => true,
            ],
            'KPI-OPE-05' => [
                'from' => 'hosting_nodes t',
                'where' => "t.status = 'active' AND t.accounts_limit > 0",
                'num' => 'COALESCE(SUM(t.accounts_used), 0)',
                'den' => 'COALESCE(SUM(t.accounts_limit), 0)',
                'mult' => 100,
                'stock' => true,
            ],
            'KPI-OPE-08' => [
                'from' => 'incidents t',
                'where' => 't.started_at BETWEEN :inicio AND :fin',
                'value' => 'COUNT(*)',
            ],
            'KPI-OPE-09' => [
                'from' => 'incidents t',
                'where' => "t.status = 'resolved' AND t.resolved_at BETWEEN :inicio AND :fin",
                'value' => 'AVG(EXTRACT(EPOCH FROM (t.resolved_at - t.started_at)) / 3600)',
            ],
            'KPI-SOP-01' => [
                'from' => 'tickets t',
                'where' => "t.status NOT IN ('resolved','closed') AND t.deleted_at IS NULL",
                'value' => 'COUNT(*)',
                'stock' => true,
            ],
            'KPI-SOP-02' => [
                'from' => 'tickets t',
                'where' => 't.first_responded_at BETWEEN :inicio AND :fin',
                'value' => 'AVG(EXTRACT(EPOCH FROM (t.first_responded_at - t.created_at)) / 60)',
            ],
            'KPI-SOP-03' => [
                'from' => 'tickets t',
                'where' => 't.resolved_at BETWEEN :inicio AND :fin',
                'value' => 'AVG(EXTRACT(EPOCH FROM (t.resolved_at - t.created_at)) / 3600 - t.sla_paused_minutes / 60.0)',
            ],
            'KPI-SOP-04' => [
                'from' => 'tickets t',
                'where' => 't.resolved_at BETWEEN :inicio AND :fin',
                'num' => 'COUNT(*) FILTER (WHERE NOT t.sla_breached)',
                'den' => 'COUNT(*)',
                'mult' => 100,
            ],
            'KPI-SOP-08' => [
                'from' => 'tickets t',
                'where' => 't.resolved_at BETWEEN :inicio AND :fin',
                'num' => 'COALESCE(SUM(t.reopened_count), 0)',
                'den' => 'COUNT(*)',
                'mult' => 100,
            ],
            'KPI-REC-01' => [
                'from' => 'complaints t',
                'where' => "t.complaint_type = 'claim' AND NOT t.is_test AND t.received_at BETWEEN :inicio AND :fin",
                'value' => 'COUNT(*)',
            ],
            'KPI-REC-02' => [
                'from' => 'complaints t',
                'where' => "t.complaint_type = 'grievance' AND NOT t.is_test AND t.received_at BETWEEN :inicio AND :fin",
                'value' => 'COUNT(*)',
            ],
            'KPI-REC-03' => [
                'from' => 'complaints t',
                'where' => 'NOT t.is_test AND t.due_at BETWEEN :inicio AND :fin',
                'num' => 'COUNT(*) FILTER (WHERE t.answered_at IS NOT NULL AND t.answered_at <= t.due_at)',
                'den' => 'COUNT(*)',
                'mult' => 100,
            ],
            'KPI-REC-05' => [
                'from' => 'complaints t',
                'where' => "t.status IN ('received','in_progress') AND NOT t.is_test AND t.due_at < :ahora",
                'value' => 'COUNT(*)',
                'stock' => true,
            ],
            'KPI-REC-06' => [
                'from' => 'complaints t',
                'where' => 'NOT t.is_test AND t.answered_at BETWEEN :inicio AND :fin',
                'value' => 'AVG(t.answered_at::date - t.received_at::date)',
            ],
            // --- Fase 2 -----------------------------------------------------------------------------------
            'KPI-COM-03' => ['compose' => 'growth'],
            'KPI-COM-06' => [
                'from' => 'service_status_history t JOIN services s ON s.id = t.service_id',
                'where' => "t.to_status IN ('terminated','cancelled') AND t.occurred_at BETWEEN :inicio AND :fin AND NOT EXISTS (
                    SELECT 1 FROM services s2 WHERE s2.customer_id = s.customer_id AND s2.organization_id = t.organization_id
                      AND COALESCE((SELECT h.to_status FROM service_status_history h WHERE h.service_id = s2.id AND h.occurred_at <= :fin ORDER BY h.occurred_at DESC, h.created_at DESC LIMIT 1),
                                   CASE WHEN s2.activated_at <= :fin THEN s2.status END) = 'active')",
                'value' => 'COUNT(DISTINCT s.customer_id)',
            ],
            'KPI-COM-07' => ['compose' => 'churn'],
            'KPI-COM-08' => ['compose' => 'arpc'],
            'KPI-COM-09' => ['compose' => 'ltv'],
            'KPI-COM-12' => [
                'from' => 'orders t',
                'where' => "t.status = 'active' AND t.activated_at BETWEEN :inicio AND :fin",
                'num' => "COALESCE(SUM(t.total_minor) FILTER (WHERE t.channel = 'online'), 0)",
                'den' => 'COALESCE(SUM(t.total_minor), 0)',
                'mult' => 100,
                'currency' => 't.currency',
            ],
            'KPI-CRM-03' => [
                'from' => 'lead_stage_changes t JOIN pipeline_stages ps ON ps.id = t.to_stage_id',
                'where' => 't.created_at BETWEEN :inicio AND :fin',
                'num' => "COUNT(DISTINCT t.lead_id) FILTER (WHERE ps.outcome = 'won')",
                'den' => "COUNT(DISTINCT t.lead_id) FILTER (WHERE ps.outcome IN ('won','lost'))",
                'mult' => 100,
            ],
            'KPI-CRM-06' => [
                'from' => 'leads t',
                'where' => "t.status = 'won' AND t.converted_at BETWEEN :inicio AND :fin",
                'value' => 'AVG(t.converted_at::date - t.created_at::date)',
            ],
            'KPI-CRM-08' => [
                'from' => 'quotes t',
                'where' => 't.deleted_at IS NULL',
                'num' => "COUNT(*) FILTER (WHERE t.status = 'accepted' AND t.accepted_at BETWEEN :inicio AND :fin)",
                'den' => 'COUNT(*) FILTER (WHERE t.sent_at BETWEEN :inicio AND :fin)',
                'mult' => 100,
            ],
            'KPI-FIN-03' => [
                'from' => 'invoice_items t JOIN invoices i ON i.id = t.invoice_id',
                'where' => "i.status NOT IN ('draft','void') AND t.period_start IS NOT NULL AND t.period_end >= t.period_start AND t.period_start <= :fin_d AND t.period_end >= :inicio_d",
                'value' => "COALESCE(SUM(ROUND((CASE WHEN i.type = 'credit_note' THEN -t.subtotal_minor ELSE t.subtotal_minor END)
                    * (LEAST(t.period_end, :fin_d) - GREATEST(t.period_start, :inicio_d) + 1)::numeric / (t.period_end - t.period_start + 1))), 0)",
                'currency' => 't.currency',
            ],
            'KPI-FIN-07' => [
                'from' => self::serviceMargin(false),
                'where' => 't.rev IS NOT NULL AND t.cost IS NOT NULL',
                'num' => 'COALESCE(SUM(t.rev - t.cost), 0)',
                'den' => 'COALESCE(SUM(t.rev), 0)',
                'mult' => 100,
                'consolidated' => true,
            ],
            'KPI-FIN-08' => [
                'from' => self::serviceMargin(true),
                'where' => 't.rev IS NOT NULL AND t.cost IS NOT NULL',
                'value' => 'COALESCE(SUM(t.rev - t.cost), 0)',
                'consolidated' => true,
            ],
            'KPI-FIN-09' => [
                'from' => self::serviceMargin(false),
                'where' => 't.rev IS NOT NULL AND t.cost IS NOT NULL',
                'value' => 'COALESCE(SUM(t.rev - t.cost), 0)',
                'consolidated' => true,
            ],
            'KPI-FIN-10' => [
                'from' => 'costs t',
                'where' => "t.kind IN ('provider_recurring','provider_one_time','license') AND t.period_month BETWEEN :inicio_d AND :fin_d",
                'value' => 'COALESCE(SUM('.self::fx('t.amount_minor', 't.cost_currency', 't.period_month').'), 0)',
                'consolidated' => true,
            ],
            'KPI-FIN-11' => [
                'from' => 'invoice_items t JOIN invoices i ON i.id = t.invoice_id',
                'where' => "t.kind = 'rebilling' AND i.status NOT IN ('draft','void') AND i.issue_date BETWEEN :inicio_d AND :fin_d",
                'value' => 'COALESCE(SUM(t.total_minor), 0)',
                'currency' => 't.currency',
            ],
            'KPI-FIN-12' => [
                'from' => 'provider_bills t',
                'where' => "t.status = 'pending' AND t.customer_id IS NOT NULL",
                'value' => 'COUNT(*)',
                'stock' => true,
            ],
            'KPI-FIN-13' => [
                'from' => 'payments t',
                'where' => "t.status = 'validated' AND t.validated_at BETWEEN :inicio AND :fin",
                'value' => 'COALESCE(SUM(t.fee_minor), 0)',
                'currency' => 't.currency',
            ],
            'KPI-FIN-14' => [
                'from' => 'invoice_items t JOIN invoices i ON i.id = t.invoice_id',
                'where' => "t.kind = 'late_fee' AND i.status NOT IN ('draft','void') AND i.issue_date BETWEEN :inicio_d AND :fin_d",
                'value' => 'COALESCE(SUM(t.total_minor), 0)',
                'currency' => 't.currency',
            ],
            'KPI-COB-07' => [
                'from' => 'service_status_history t',
                'where' => "t.to_status = 'suspended' AND t.trigger_source = 'dunning' AND t.occurred_at BETWEEN :inicio AND :fin",
                'value' => 'COUNT(*)',
            ],
            'KPI-COB-08' => [
                'from' => 'service_status_history t',
                'where' => "t.from_status = 'suspended' AND t.to_status = 'active' AND t.trigger_source = 'payment' AND t.occurred_at BETWEEN :inicio AND :fin",
                'value' => 'COUNT(*)',
            ],
            'KPI-OPE-02' => [
                'from' => 'services t',
                'where' => 't.commercial_due_date BETWEEN :inicio_d AND :fin_d AND t.deleted_at IS NULL',
                'num' => "COUNT(*) FILTER (WHERE t.status = 'active')",
                'den' => 'COUNT(*)',
                'mult' => 100,
            ],
            'KPI-OPE-06' => [
                'from' => 'backup_runs t',
                'where' => 't.finished_at BETWEEN :inicio AND :fin',
                'num' => "COUNT(*) FILTER (WHERE t.status = 'succeeded')",
                'den' => "COUNT(*) FILTER (WHERE t.status IN ('succeeded','failed','partial'))",
                'mult' => 100,
            ],
            'KPI-OPE-07' => [
                'from' => 'monitor_results t JOIN monitors m ON m.id = t.monitor_id',
                'where' => 'm.is_active AND t.checked_at BETWEEN :inicio AND :fin',
                'num' => "COUNT(*) FILTER (WHERE t.status = 'up')",
                'den' => 'COUNT(*)',
                'mult' => 100,
            ],
            'KPI-OPE-10' => [
                'from' => 'migration_items t JOIN migration_batches b ON b.id = t.migration_batch_id',
                'where' => "b.status <> 'cancelled'",
                'num' => "COUNT(*) FILTER (WHERE t.status IN ('verified','closed'))",
                'den' => 'COUNT(*)',
                'mult' => 100,
                'stock' => true,
            ],
            'KPI-OPE-11' => [
                'from' => 'alerts t',
                'where' => "t.status IN ('open','acknowledged')",
                'value' => 'COUNT(*)',
                'stock' => true,
            ],
            'KPI-SOP-05' => [
                'from' => 'satisfaction_surveys t JOIN tickets tk ON tk.id = t.ticket_id',
                'where' => 't.answered_at BETWEEN :inicio AND :fin',
                'num' => 'COUNT(*) FILTER (WHERE t.score >= 4)',
                'den' => 'COUNT(*)',
                'mult' => 100,
            ],
            'KPI-SOP-06' => [
                'from' => 'satisfaction_surveys t',
                'where' => 't.answered_at BETWEEN :inicio AND :fin',
                'value' => 'AVG(t.score)',
            ],
            'KPI-SOP-07' => [
                'from' => 'tickets t',
                'where' => "t.status NOT IN ('resolved','closed') AND t.deleted_at IS NULL AND t.assignee_id IS NOT NULL",
                'value' => 'COUNT(*)',
                'dim' => ['owner_user_id' => 't.assignee_id'],
                'stock' => true,
            ],
            'KPI-REC-04' => [
                'from' => 'complaints t',
                'where' => "t.status IN ('received','in_progress') AND NOT t.is_test AND t.due_at BETWEEN :ahora AND :habil",
                'value' => 'COUNT(*)',
                'stock' => true,
            ],
            'KPI-WEB-01' => [
                'from' => 'orders t',
                'where' => "t.channel = 'online' AND t.created_at BETWEEN :inicio AND :fin",
                'value' => 'COUNT(*)',
            ],
            'KPI-WEB-02' => [
                'from' => 'carts t',
                'where' => 't.created_at BETWEEN :inicio AND :fin OR t.abandoned_at BETWEEN :inicio AND :fin',
                'num' => "COUNT(*) FILTER (WHERE t.status = 'abandoned' AND t.abandoned_at BETWEEN :inicio AND :fin)",
                'den' => 'COUNT(*) FILTER (WHERE t.created_at BETWEEN :inicio AND :fin)',
                'mult' => 100,
            ],
            'KPI-WEB-03' => [
                'from' => 'carts t',
                'where' => "t.abandoned_at IS NOT NULL AND t.status = 'converted' AND t.converted_at BETWEEN :inicio AND :fin",
                'value' => 'COUNT(*)',
            ],
            'KPI-WEB-04' => [
                'from' => "carts t LEFT JOIN checkout_sessions cs ON cs.cart_id = t.id AND cs.status = 'completed' AND cs.completed_at BETWEEN :inicio AND :fin",
                'where' => 't.created_at BETWEEN :inicio AND :fin OR cs.id IS NOT NULL',
                'num' => 'COUNT(DISTINCT cs.id)',
                'den' => 'COUNT(DISTINCT t.id) FILTER (WHERE t.created_at BETWEEN :inicio AND :fin)',
                'mult' => 100,
                'dim' => ['brand_id' => 't.brand_id'],
            ],
            'KPI-WEB-05' => [
                'from' => 'whois_lookups t',
                'where' => "t.result NOT IN ('rate_limited','captcha_required') AND t.created_at BETWEEN :inicio AND :fin",
                'value' => 'COUNT(*)',
            ],
            'KPI-WEB-06' => [
                'from' => 'cart_items t JOIN carts c ON c.id = t.cart_id',
                'where' => "t.domain_action = 'register' AND c.status = 'converted' AND c.converted_at BETWEEN :inicio AND :fin",
                'value' => 'COUNT(*)',
            ],
            'KPI-WEB-07' => [
                'from' => 'whois_lookups t',
                'where' => "t.result = 'available' AND t.created_at BETWEEN :inicio AND :fin",
                'num' => "(SELECT COUNT(*) FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE ci.organization_id = :org AND ci.domain_action = 'register' AND c.status = 'converted' AND c.converted_at BETWEEN :inicio AND :fin)",
                'den' => 'COUNT(DISTINCT t.domain_name)',
                'mult' => 100,
            ],
            'KPI-WEB-08' => [
                'from' => 'whois_lookups t',
                'where' => "t.result IN ('rate_limited','captcha_required') AND t.created_at BETWEEN :inicio AND :fin",
                'value' => 'COUNT(*)',
            ],
            'KPI-WEB-09' => [
                'from' => 'web_form_submissions t',
                'where' => "t.status = 'routed' AND t.routed_at BETWEEN :inicio AND :fin",
                'value' => 'COUNT(*)',
            ],
        ];
    }
}
