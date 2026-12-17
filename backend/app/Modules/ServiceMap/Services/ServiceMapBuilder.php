<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Services;

use App\Modules\ServiceMap\Models\ClientProject;
use App\Modules\ServiceMap\Models\ComponentDependency;
use App\Modules\ServiceMap\Models\ComponentMetric;
use App\Modules\ServiceMap\Models\ProjectComponent;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Arma el mapa de servicios de un cliente (docs/00, M-MAP): proyectos, sus
 * componentes (nodos), las dependencias entre ellos (aristas) y la última
 * lectura de cada métrica. Vista de panel: incluye los componentes no visibles
 * al cliente. Con `$customerView` (portal) solo viajan los proyectos activos, los componentes
 * visibles y las métricas públicas. Todo se filtra por organización (scope global + comprobación del cliente).
 */
final class ServiceMapBuilder
{
    public function __construct(private readonly CurrentOrganization $organization) {}

    /** @return list<array<string, mixed>> */
    public function forCustomer(string $customerId, bool $customerView = false): array
    {
        // El cliente se valida por consulta directa: no se importan modelos de Customers.
        $exists = DB::table('customers')
            ->where('id', $customerId)
            ->where('organization_id', $this->organization->id())
            ->whereNull('deleted_at')
            ->exists();
        if (! $exists) {
            throw (new ModelNotFoundException)->setModel('customers', [$customerId]);
        }

        $projects = ClientProject::query()->where('customer_id', $customerId)
            ->when($customerView, fn ($q) => $q->where('status', 'active'))
            ->orderBy('name')->get();
        if ($projects->isEmpty()) {
            return [];
        }

        $components = ProjectComponent::query()->whereIn('client_project_id', $projects->modelKeys())
            ->when($customerView, fn ($q) => $q->where('visible_to_customer', true))
            ->orderBy('sort_order')->orderBy('public_label')->get();
        $ids = $components->modelKeys();

        $dependencies = $ids === [] ? collect() : ComponentDependency::query()
            ->whereIn('from_component_id', $ids)->whereIn('to_component_id', $ids)->get();

        $metrics = $ids === [] ? collect() : ComponentMetric::query()
            ->whereIn('project_component_id', $ids)
            ->when($customerView, fn ($q) => $q->where('is_public', true))
            ->orderByDesc('measured_at')->get()
            ->unique(fn (ComponentMetric $m): string => $m->project_component_id.'|'.$m->metric)
            ->groupBy('project_component_id');

        return $projects->map(function (ClientProject $project) use ($components, $dependencies, $metrics): array {
            $nodes = $components->where('client_project_id', $project->id)->values();
            $nodeIds = $nodes->modelKeys();

            return [
                'project' => $project,
                'components' => $nodes->map(fn (ProjectComponent $c): array => [
                    'component' => $c,
                    'metrics' => ($metrics[$c->id] ?? collect())->values(),
                ])->all(),
                'dependencies' => $dependencies
                    ->filter(fn (ComponentDependency $d): bool => in_array($d->from_component_id, $nodeIds, true))
                    ->values()->all(),
            ];
        })->all();
    }
}
