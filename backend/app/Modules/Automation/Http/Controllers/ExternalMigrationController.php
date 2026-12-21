<?php

declare(strict_types=1);

namespace App\Modules\Automation\Http\Controllers;

use App\Modules\Automation\Actions\InvalidExternalMigrationTransition;
use App\Modules\Automation\Actions\TransitionExternalMigration;
use App\Modules\Automation\Http\Resources\ExternalMigrationItemResource;
use App\Modules\Automation\Http\Resources\ExternalMigrationResource;
use App\Modules\Automation\Jobs\RunExternalMigration;
use App\Modules\Automation\Models\ExternalMigration;
use App\Modules\Automation\Models\ExternalMigrationItem;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Migración desde otros sistemas (AUT §28, máquina 35): CRUD + analizar, simular, ejecutar y cancelar. */
final class ExternalMigrationController
{
    public function __construct(
        private readonly TransitionExternalMigration $transition,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        // Los filtros llegan como filter[...] (parámetro Filter del OpenAPI), no planos.
        $request->validate([
            'filter.status' => ['sometimes', 'nullable', Rule::in(ExternalMigration::STATUSES)],
            'filter.source_system' => ['sometimes', 'nullable', Rule::in(ExternalMigration::SOURCE_SYSTEMS)],
        ]);
        $query = ExternalMigration::query()
            ->when($request->input('filter.status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('filter.source_system'), fn ($q, $s) => $q->where('source_system', $s));

        return CursorPagination::respond($query, $request, ['created_at', 'status', 'source_system'], ExternalMigrationResource::class, 'created_at');
    }

    public function show(string $id): JsonResponse
    {
        return $this->respond($this->find($id));
    }

    public function store(Request $request): JsonResponse
    {
        // Las referencias deben pertenecer a la organización actual: nunca un archivo, un
        // secreto de la Bóveda ni una cuenta de inquilino de otra organización.
        $orgId = app(\App\Shared\Organization\CurrentOrganization::class)->id();
        $data = $request->validate([
            'source_system' => ['required', Rule::in(ExternalMigration::SOURCE_SYSTEMS)],
            'source_kind' => ['required', Rule::in(ExternalMigration::SOURCE_KINDS)],
            'source_version' => ['sometimes', 'nullable', 'string', 'max:50'],
            'file_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('files', 'id')->where('organization_id', $orgId)->whereNull('deleted_at')],
            'credentials_secret_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('secrets', 'id')->where('organization_id', $orgId)],
            'tenant_account_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('tenant_accounts', 'id')->where('organization_id', $orgId)],
            'entities' => ['required', 'array', 'min:1'],
            'entities.*' => [Rule::in(ExternalMigration::ENTITIES)],
            'mapping' => ['sometimes', 'array'],
        ]);

        // El origen por API exige credenciales; el volcado o CSV exige archivo (CHECK en BD).
        if ($data['source_kind'] === 'api' && empty($data['credentials_secret_id'])) {
            throw ProblemException::validation(['credentials_secret_id' => ['El origen por API exige credenciales de solo lectura en la Bóveda.']]);
        }
        if ($data['source_kind'] !== 'api' && empty($data['file_id'])) {
            throw ProblemException::validation(['file_id' => ['El volcado o paquete CSV exige un archivo.']]);
        }

        $migration = new ExternalMigration;
        $migration->fill([
            'source_system' => $data['source_system'],
            'source_kind' => $data['source_kind'],
            'source_version' => $data['source_version'] ?? null,
            'file_id' => $data['file_id'] ?? null,
            'credentials_secret_id' => $data['credentials_secret_id'] ?? null,
            'tenant_account_id' => $data['tenant_account_id'] ?? null,
            'entities' => array_values(array_unique($data['entities'])),
            'mapping' => $data['mapping'] ?? [],
            'status' => 'draft',
        ]);
        $migration->save();

        $this->audit->record('external_migration.created', 'external_migration', $migration->id, null, $migration->refresh()->attributesToArray());

        return (new ExternalMigrationResource($migration))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $migration = $this->find($id);
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'mapping' => ['sometimes', 'array'],
            'entities' => ['sometimes', 'array', 'min:1'],
            'entities.*' => [Rule::in(ExternalMigration::ENTITIES)],
            'source_version' => ['sometimes', 'nullable', 'string', 'max:50'],
        ]);
        VersionGuard::check($migration, $data['version']);

        if (! in_array($migration->status, ['draft', 'mapped', 'failed'], true)) {
            throw ProblemException::badRequest('Solo se puede editar una migración en borrador, mapeada o fallida.');
        }

        $before = $migration->only(['mapping', 'entities', 'source_version']);
        $migration->fill(array_intersect_key($data, array_flip(['mapping', 'entities', 'source_version'])));
        $migration->save();

        $this->audit->record('external_migration.updated', 'external_migration', $migration->id, $before, $migration->only(['mapping', 'entities', 'source_version']));

        return $this->respond($migration);
    }

    public function analyze(string $id): JsonResponse
    {
        $migration = $this->find($id);
        ($this->transition)($migration, 'analyzing');
        RunExternalMigration::dispatch($migration->id, 'analyze');

        return $this->respond($migration);
    }

    public function dryRun(string $id): JsonResponse
    {
        $migration = $this->find($id);
        if ($migration->status !== 'mapped') {
            throw InvalidExternalMigrationTransition::between($migration->status, 'dry_run_ready');
        }
        if (! $this->mappingComplete($migration)) {
            throw ProblemException::validation(['mapping' => ['Completa el mapeo de productos, estados y monedas antes de simular.']]);
        }
        RunExternalMigration::dispatch($migration->id, 'dry_run');

        return $this->respond($migration->refresh());
    }

    public function run(string $id): JsonResponse
    {
        $migration = $this->find($id);
        ($this->transition)($migration, 'importing');
        RunExternalMigration::dispatch($migration->id, 'import');

        return $this->respond($migration);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $migration = $this->find($id);
        $data = $request->validate(['reason' => ['required', 'string', 'min:1', 'max:2000']]);
        ($this->transition)($migration, 'cancelled', ['reason' => $data['reason']]);

        return $this->respond($migration);
    }

    public function items(Request $request): JsonResponse
    {
        // Los filtros llegan como filter[...] (parámetro Filter del OpenAPI), no planos.
        $request->validate([
            'filter.external_migration_id' => ['required', 'uuid'],
            'filter.status' => ['sometimes', 'nullable', Rule::in(ExternalMigrationItem::STATUSES)],
            'filter.entity' => ['sometimes', 'nullable', Rule::in(ExternalMigration::ENTITIES)],
        ]);
        $migrationId = (string) $request->input('filter.external_migration_id');
        // query() aplica el scope de organización: una migración de otra org da notFound.
        if (! ExternalMigration::query()->whereKey($migrationId)->exists()) {
            throw ProblemException::notFound();
        }
        $query = ExternalMigrationItem::query()
            ->where('external_migration_id', $migrationId)
            ->when($request->input('filter.status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('filter.entity'), fn ($q, $e) => $q->where('entity', $e));

        return CursorPagination::respond($query, $request, ['created_at', 'status', 'entity'], ExternalMigrationItemResource::class, 'created_at');
    }

    private function find(string $id): ExternalMigration
    {
        $migration = ExternalMigration::query()->whereKey($id)->first();
        if ($migration === null) {
            throw ProblemException::notFound();
        }

        return $migration;
    }

    private function mappingComplete(ExternalMigration $migration): bool
    {
        // El mapeo debe existir para cada entidad elegida (productos, estados, monedas).
        $mapping = (array) $migration->mapping;

        foreach ((array) $migration->entities as $entity) {
            if (! array_key_exists($entity, $mapping)) {
                return false;
            }
        }

        return $mapping !== [];
    }

    private function respond(ExternalMigration $migration): JsonResponse
    {
        return (new ExternalMigrationResource($migration->refresh()))->response()->setStatusCode(200);
    }
}
