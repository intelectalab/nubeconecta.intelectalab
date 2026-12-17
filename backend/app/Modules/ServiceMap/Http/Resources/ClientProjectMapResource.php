<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de PANEL (incluye notas internas y vínculos a proveedor/recurso).
 * El portal tendrá su propio Resource: nunca recibe estos campos.
 *
 * @property array{project: \App\Modules\ServiceMap\Models\ClientProject, components: list<array<string, mixed>>, dependencies: list<\App\Modules\ServiceMap\Models\ComponentDependency>} $resource
 */
final class ClientProjectMapResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $p = $this->resource['project'];

        return [
            'id' => $p->id,
            'customer_id' => $p->customer_id,
            'name' => $p->name,
            'description' => $p->description,
            'status' => $p->status,
            'technical_owner_id' => $p->technical_owner_id,
            'version' => $p->version,
            'components' => array_map(static function (array $row): array {
                $c = $row['component'];

                return [
                    'id' => $c->id,
                    'kind' => $c->kind,
                    'public_label' => $c->public_label,
                    'internal_name' => $c->internal_name,
                    'environment' => $c->environment,
                    'visible_to_customer' => (bool) $c->visible_to_customer,
                    'sync_mode' => $c->sync_mode,
                    'last_reviewed_at' => $c->last_reviewed_at,
                    'service_id' => $c->service_id,
                    'resource_id' => $c->resource_id,
                    'provider_account_id' => $c->provider_account_id,
                    'usage_info' => $c->usage_info,
                    'notes_internal' => $c->notes_internal,
                    'sort_order' => $c->sort_order,
                    'version' => $c->version,
                    'metrics' => $row['metrics']->map(static fn ($m): array => [
                        'metric' => $m->metric,
                        'value' => $m->value,
                        'unit' => $m->unit,
                        'is_public' => (bool) $m->is_public,
                        'source' => $m->source,
                        'measured_at' => $m->measured_at,
                    ])->all(),
                ];
            }, $this->resource['components']),
            'dependencies' => array_map(static fn ($d): array => [
                'id' => $d->id,
                'from_component_id' => $d->from_component_id,
                'to_component_id' => $d->to_component_id,
                'kind' => $d->kind,
            ], $this->resource['dependencies']),
        ];
    }
}
