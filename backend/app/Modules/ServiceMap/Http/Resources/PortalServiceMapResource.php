<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de PORTAL: lista blanca explícita. Nunca incluye internal_name, notes_internal,
 * provider_account_id, resource_id, service_id, usage_info ni al responsable técnico.
 * El constructor del mapa ya entrega solo componentes visibles y métricas públicas.
 *
 * @property array{project: \App\Modules\ServiceMap\Models\ClientProject, components: list<array<string, mixed>>, dependencies: list<\App\Modules\ServiceMap\Models\ComponentDependency>} $resource
 */
final class PortalServiceMapResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $p = $this->resource['project'];

        return [
            'id' => $p->id,
            'name' => $p->name,
            'description' => $p->description,
            'components' => array_map(static fn (array $row): array => [
                'id' => $row['component']->id,
                'kind' => $row['component']->kind,
                'label' => $row['component']->public_label,
                'environment' => $row['component']->environment,
                'last_reviewed_at' => $row['component']->last_reviewed_at,
                'metrics' => $row['metrics']->map(static fn ($m): array => [
                    'metric' => $m->metric,
                    'value' => $m->value,
                    'unit' => $m->unit,
                    'measured_at' => $m->measured_at,
                ])->all(),
            ], $this->resource['components']),
            'dependencies' => array_map(static fn ($d): array => [
                'from_component_id' => $d->from_component_id,
                'to_component_id' => $d->to_component_id,
                'kind' => $d->kind,
            ], $this->resource['dependencies']),
        ];
    }
}
