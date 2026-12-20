<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Resources;

use App\Modules\Sales\Models\QuotePhase;
use App\Modules\Sales\Models\QuotePhaseItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Propuesta de proyecto (quotes.kind = project) con fases y alcance de la versión
 * vigente. Es del panel del inquilino; el portal y la web nunca la reciben.
 */
final class ProjectQuoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = (new QuoteResource($this->resource))->toArray($request);
        $version = $this->resource->relationLoaded('currentVersion') ? $this->resource->currentVersion : null;
        if ($version === null) {
            return $data;
        }

        $phases = $version->relationLoaded('phases') ? $version->phases : collect();
        $conditional = (int) $phases->where('activation', '!=', 'always')->sum('amount_minor');
        $total = (int) $phases->sum('amount_minor');

        $data['accepted_scenario_id'] = $this->resource->accepted_scenario_id;
        // Presente solo en el detalle (show): id del proyecto de Work para listar sus hitos.
        $data['work_project_id'] = $this->resource->work_project_id ?? null;
        $data['current_version_data'] = [
            'id' => $version->id, 'version_number' => $version->version_number, 'locale' => $version->locale,
            'currency' => trim((string) $version->currency), 'valid_until' => $version->valid_until?->toDateString(),
            'one_time_total_minor' => $version->one_time_total_minor, 'recurring_total_minor' => $version->recurring_total_minor,
            'tax_minor' => $version->tax_minor, 'terms' => $version->terms, 'change_note' => $version->change_note,
            'pdf_file_id' => $version->pdf_file_id, 'diagram_file_id' => $version->diagram_file_id, 'created_at' => $version->created_at,
            'project_name' => $version->project_name, 'service_label' => $version->service_label, 'modality' => $version->modality,
            'issued_on' => $version->issued_on?->toDateString(), 'revised_on' => $version->revised_on?->toDateString(),
            'phases' => $phases->map(fn (QuotePhase $p): array => [
                'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'summary' => $p->summary,
                'min_weeks' => $p->min_weeks, 'max_weeks' => $p->max_weeks, 'hours' => $p->hours === null ? null : (string) $p->hours,
                'amount_minor' => $p->amount_minor, 'currency' => trim((string) $p->currency), 'activation' => $p->activation,
                'trigger_description' => $p->trigger_description, 'sort_order' => $p->sort_order,
                'items' => $p->relationLoaded('items') ? $p->items->map(fn (QuotePhaseItem $i): array => [
                    'id' => $i->id, 'component' => $i->component, 'activities' => $i->activities,
                    'hours' => $i->hours === null ? null : (string) $i->hours, 'sort_order' => $i->sort_order,
                ])->values()->all() : [],
            ])->values()->all(),
            'clauses' => ($version->relationLoaded('clauses') ? $version->clauses : collect())->map(fn ($c): array => [
                'id' => $c->id, 'kind' => $c->kind, 'body' => $c->body, 'sort_order' => $c->sort_order, 'proposal_clause_id' => $c->proposal_clause_id,
            ])->values()->all(),
            'support_days_per_phase' => $version->support_days_per_phase, 'golive_support_months' => $version->golive_support_months,
            'scenarios' => ($version->relationLoaded('scenarios') ? $version->scenarios : collect())->map(fn ($s): array => [
                'id' => $s->id, 'name' => $s->name, 'mechanism' => $s->mechanism,
                'service_amount' => ['amount_minor' => $s->service_amount_minor, 'currency' => trim((string) $s->currency)],
                'provider_estimate_min' => $s->provider_estimate_min_minor === null ? null : ['amount_minor' => $s->provider_estimate_min_minor, 'currency' => trim((string) $s->provider_currency)],
                'provider_estimate_max' => $s->provider_estimate_max_minor === null ? null : ['amount_minor' => $s->provider_estimate_max_minor, 'currency' => trim((string) $s->provider_currency)],
                'provider_period' => $s->provider_period, 'note' => $s->note, 'is_recommended' => $s->is_recommended, 'sort_order' => $s->sort_order,
            ])->values()->all(),
            'total_minor' => $total,
            'conditional_subtotal_minor' => $conditional,
            'committed_subtotal_minor' => $total - $conditional,
        ];

        // Enviar sin plano se permite, pero se advierte (RN-SAL-013).
        $data['warnings'] = $version->diagram_file_id === null ? ['diagram_missing'] : [];

        return $data;
    }
}
