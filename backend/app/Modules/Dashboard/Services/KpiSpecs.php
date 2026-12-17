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
 *
 * @phpstan-type Spec array{from?: string, where?: string, value?: string, num?: string, den?: string, mult?: int, currency?: string, stock?: bool, derive?: array{code: string, factor: int}}
 */
final class KpiSpecs
{
    private const OPEN = "('issued','partially_paid','overdue')";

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
        ];
    }
}
