<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Services;

use App\Modules\ServiceMap\Models\ClientProject;
use App\Modules\ServiceMap\Models\ComponentDependency;
use App\Modules\ServiceMap\Models\ComponentMetric;
use App\Modules\ServiceMap\Models\ProjectComponent;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;

/**
 * Escrituras del mapa de servicios (M-MAP fase 2). Toda escritura corre en transacción,
 * valida la integridad entre registros (misma organización y mismo proyecto) y queda
 * en la auditoría. Los modelos llevan el scope de organización: un id ajeno no se encuentra.
 */
final class ServiceMapWriter
{
    private const PROJECT_FIELDS = ['name', 'description', 'status', 'technical_owner_id'];

    private const COMPONENT_FIELDS = ['kind', 'public_label', 'internal_name', 'resource_id', 'provider_account_id', 'service_id', 'environment', 'visible_to_customer', 'sync_mode', 'last_reviewed_at', 'usage_info', 'notes_internal', 'sort_order'];

    public function __construct(private readonly AuditLogger $audit, private readonly CurrentOrganization $organization) {}

    /** @param array<string, mixed> $data */
    public function createProject(array $data): ClientProject
    {
        return DB::transaction(function () use ($data): ClientProject {
            $project = new ClientProject;
            $project->forceFill(['customer_id' => $data['customer_id']] + array_intersect_key($data, array_flip(self::PROJECT_FIELDS)))->save();
            $project->refresh();
            $this->audit->record('service_map.project.created', 'client_project', $project->id, null, $project->attributesToArray(), [], $project->customer_id);

            return $project;
        });
    }

    /** @param array<string, mixed> $data */
    public function updateProject(string $id, array $data): ClientProject
    {
        return DB::transaction(function () use ($id, $data): ClientProject {
            $project = ClientProject::query()->lockForUpdate()->findOrFail($id);
            VersionGuard::check($project, $data['version']);
            $before = $project->attributesToArray();
            $project->forceFill(array_intersect_key($data, array_flip(self::PROJECT_FIELDS)))->save();
            $project->refresh();
            $this->audit->record('service_map.project.updated', 'client_project', $project->id, $before, $project->attributesToArray(), [], $project->customer_id);

            return $project;
        });
    }

    public function deleteProject(string $id, mixed $version): void
    {
        DB::transaction(function () use ($id, $version): void {
            $project = ClientProject::query()->lockForUpdate()->findOrFail($id);
            if ($version !== null) {
                VersionGuard::check($project, $version);
            }
            if (ProjectComponent::query()->where('client_project_id', $project->id)->exists()) {
                throw ProblemException::validation(['id' => ['El proyecto tiene componentes: elimínelos primero.']]);
            }
            $before = $project->attributesToArray();
            $project->delete();
            $this->audit->record('service_map.project.deleted', 'client_project', $project->id, $before, null, [], $project->customer_id);
        });
    }

    /** @param array<string, mixed> $data */
    public function createComponent(array $data): ProjectComponent
    {
        return DB::transaction(function () use ($data): ProjectComponent {
            $project = ClientProject::query()->findOrFail($data['client_project_id']);
            $component = new ProjectComponent;
            $component->forceFill(['client_project_id' => $project->id] + array_intersect_key($data, array_flip(self::COMPONENT_FIELDS)))->save();
            $component->refresh();
            $this->audit->record('service_map.component.created', 'project_component', $component->id, null, $component->attributesToArray(), [], $project->customer_id);

            return $component;
        });
    }

    /** @param array<string, mixed> $data */
    public function updateComponent(string $id, array $data): ProjectComponent
    {
        return DB::transaction(function () use ($id, $data): ProjectComponent {
            $component = ProjectComponent::query()->lockForUpdate()->findOrFail($id);
            VersionGuard::check($component, $data['version']);
            $before = $component->attributesToArray();
            $component->forceFill(array_intersect_key($data, array_flip(self::COMPONENT_FIELDS)))->save();
            $component->refresh();
            $this->audit->record('service_map.component.updated', 'project_component', $component->id, $before, $component->attributesToArray(), [], $this->customerOf($component));

            return $component;
        });
    }

    public function deleteComponent(string $id, mixed $version): void
    {
        DB::transaction(function () use ($id, $version): void {
            $component = ProjectComponent::query()->lockForUpdate()->findOrFail($id);
            if ($version !== null) {
                VersionGuard::check($component, $version);
            }
            $before = $component->attributesToArray();
            // Las dependencias no tienen borrado lógico: las aristas del nodo se retiran con él.
            $removed = ComponentDependency::query()
                ->where(fn ($q) => $q->where('from_component_id', $component->id)->orWhere('to_component_id', $component->id))
                ->delete();
            $component->delete();
            $this->audit->record('service_map.component.deleted', 'project_component', $component->id, $before, null, ['dependencies_removed' => $removed], $this->customerOf($component));
        });
    }

    /** @param array<string, mixed> $data */
    public function createDependency(array $data): ComponentDependency
    {
        return DB::transaction(function () use ($data): ComponentDependency {
            // El scope de organización hace que un componente ajeno "no exista" (422, no 404, para el cuerpo).
            $from = ProjectComponent::query()->find($data['from_component_id']);
            $to = ProjectComponent::query()->find($data['to_component_id']);
            if ($from === null) {
                throw ProblemException::validation(['from_component_id' => ['El componente de origen no existe.']]);
            }
            if ($to === null) {
                throw ProblemException::validation(['to_component_id' => ['El componente de destino no existe.']]);
            }
            if ($from->id === $to->id) {
                throw ProblemException::validation(['to_component_id' => ['Un componente no puede depender de sí mismo.']]);
            }
            if ($from->client_project_id !== $to->client_project_id) {
                throw ProblemException::validation(['to_component_id' => ['Ambos componentes deben ser del mismo proyecto.']]);
            }
            $exists = ComponentDependency::query()->where('from_component_id', $from->id)
                ->where('to_component_id', $to->id)->where('kind', $data['kind'])->exists();
            if ($exists) {
                throw ProblemException::validation(['kind' => ['Esa dependencia ya existe.']]);
            }

            $dependency = new ComponentDependency;
            $dependency->forceFill(['from_component_id' => $from->id, 'to_component_id' => $to->id, 'kind' => $data['kind']])->save();
            $dependency->refresh();
            $this->audit->record('service_map.dependency.created', 'component_dependency', $dependency->id, null, $dependency->attributesToArray(), [], $this->customerOf($from));

            return $dependency;
        });
    }

    public function deleteDependency(string $id): void
    {
        DB::transaction(function () use ($id): void {
            $dependency = ComponentDependency::query()->lockForUpdate()->findOrFail($id);
            $before = $dependency->attributesToArray();
            $from = ProjectComponent::withTrashed()->find($dependency->from_component_id);
            $dependency->delete();
            $this->audit->record('service_map.dependency.deleted', 'component_dependency', $dependency->id, $before, null, [], $from ? $this->customerOf($from) : null);
        });
    }

    /** @param array<string, mixed> $data */
    public function recordMetric(string $componentId, array $data): ComponentMetric
    {
        return DB::transaction(function () use ($componentId, $data): ComponentMetric {
            $component = ProjectComponent::query()->findOrFail($componentId);
            $metric = new ComponentMetric;
            // Lo que escribe el operador es una lectura manual; las de `api` las escribe el conector.
            $metric->forceFill(['project_component_id' => $component->id, 'source' => 'manual', 'is_public' => (bool) ($data['is_public'] ?? false)]
                + array_intersect_key($data, array_flip(['metric', 'value', 'unit', 'measured_at'])))->save();
            $metric->refresh();
            $this->audit->record('service_map.metric.recorded', 'component_metric', $metric->id, null, $metric->attributesToArray(), [], $this->customerOf($component));

            return $metric;
        });
    }

    private function customerOf(ProjectComponent $component): ?string
    {
        return ClientProject::withTrashed()->whereKey($component->client_project_id)->value('customer_id');
    }
}
