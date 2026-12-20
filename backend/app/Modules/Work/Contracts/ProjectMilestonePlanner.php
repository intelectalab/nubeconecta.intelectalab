<?php

declare(strict_types=1);

namespace App\Modules\Work\Contracts;

/**
 * Contrato con el que otros módulos (Sales, al aceptar una propuesta de proyecto, RN-SAL-014)
 * piden a Work el proyecto y sus hitos, sin importar sus modelos. Work no factura (RN-WRK-003).
 */
interface ProjectMilestonePlanner
{
    /**
     * Crea el proyecto de trabajo de una propuesta con un hito por fase. Idempotente por `quote_id`:
     * si el proyecto ya existe lo devuelve sin crear nada. La primera fase `always` queda activa y las demás pendientes.
     *
     * @param array{
     *   quote_id: string, code: string, name: string, customer_id: ?string, owner_id: ?string,
     *   support_days_per_phase: ?int, golive_support_months: ?int,
     *   phases: list<array{quote_phase_id: string, name: string, sort_order: int, activation: string, hours: ?string, amount_minor: int, currency: string}>
     * } $plan
     * @return array{work_project_id: string, created: bool, milestone_count: int}
     */
    public function planFromQuote(array $plan): array;

    /**
     * Id del proyecto de trabajo creado al aceptar una propuesta, o null si aún no existe.
     * Lo usa Sales para mostrar los hitos de una propuesta aceptada sin importar modelos de Work.
     */
    public function projectIdForQuote(string $quoteId): ?string;
}
