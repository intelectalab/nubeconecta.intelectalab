<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Sales\Http\Resources\ProposalClauseResource;
use App\Modules\Sales\Models\ProposalClause;
use App\Modules\Sales\Services\ProposalClauseLibrary;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\TenantFeatures;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Biblioteca de condiciones de propuestas (§30, RN-SAL-015). Escrituras bajo
 * `feature:custom_projects`; la lectura queda abierta si la organización ya tiene
 * condiciones (solo lectura al retirar la función). Editar o borrar aquí no toca las
 * condiciones ya copiadas a propuestas (`quote_clauses`).
 */
final class ProposalClauseController
{
    public function __construct(
        private readonly TenantFeatures $features,
        private readonly CurrentOrganization $organization,
        private readonly ProposalClauseLibrary $library,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $org = $this->organization->id();
        $hasFeature = $org !== null && $this->features->has($org, 'custom_projects');
        if (! $hasFeature && ($org === null || ! ProposalClause::query()->exists())) {
            $this->features->assertHas('custom_projects', $org);
        }
        $request->validate([
            'filter.kind' => ['sometimes', Rule::in(ProposalClause::KINDS)], 'filter.is_active' => ['sometimes', 'boolean'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);
        if ($hasFeature) {
            $this->library->seedIfEmpty($org);
        }
        $query = ProposalClause::query();
        if (is_string($kind = $request->input('filter.kind'))) {
            $query->where('kind', $kind);
        }
        if ($request->has('filter.is_active')) {
            $query->where('is_active', $request->boolean('filter.is_active'));
        }
        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('body', 'ilike', "%{$q}%")->orWhere('title', 'ilike', "%{$q}%"));
        }

        return CursorPagination::respond($query, $request, ['sort_order', 'kind', 'created_at'], ProposalClauseResource::class, 'sort_order');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());
        $clause = DB::transaction(function () use ($data): ProposalClause {
            $clause = new ProposalClause;
            $clause->forceFill([
                'kind' => $data['kind'], 'title' => $data['title'] ?? null, 'body' => $data['body'], 'tags' => $data['tags'] ?? [],
                'is_active' => $data['is_active'] ?? true,
                'sort_order' => (int) ProposalClause::query()->max('sort_order') + 1,
            ])->save();
            $this->audit->record('proposal_clause.created', 'proposal_clause', $clause->id, null, $clause->attributesToArray());

            return $clause->refresh();
        });

        return (new ProposalClauseResource($clause))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): ProposalClauseResource
    {
        $data = $request->validate($this->rules(true) + ['version' => ['sometimes', 'integer']]);
        $clause = DB::transaction(function () use ($id, $data): ProposalClause {
            $clause = ProposalClause::query()->lockForUpdate()->findOrFail($id);
            if (array_key_exists('version', $data)) {
                VersionGuard::check($clause, $data['version']);
            }
            $before = $clause->attributesToArray();
            $clause->forceFill(array_intersect_key($data, array_flip(['kind', 'title', 'body', 'tags', 'is_active'])))->save();
            $this->audit->record('proposal_clause.updated', 'proposal_clause', $clause->id, $before, $clause->refresh()->attributesToArray());

            return $clause;
        });

        return new ProposalClauseResource($clause);
    }

    public function destroy(string $id): JsonResponse
    {
        DB::transaction(function () use ($id): void {
            $clause = ProposalClause::query()->lockForUpdate()->findOrFail($id);
            $before = $clause->attributesToArray();
            $clause->delete(); // quote_clauses.proposal_clause_id pasa a NULL: las propuestas conservan su copia.
            $this->audit->record('proposal_clause.deleted', 'proposal_clause', $id, $before, null);
        });

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function rules(bool $partial = false): array
    {
        $lead = $partial ? ['sometimes'] : ['required'];

        return [
            'kind' => [...$lead, Rule::in(ProposalClause::KINDS)],
            'title' => ['sometimes', 'nullable', 'string', 'max:200'],
            'body' => [...$lead, 'string', 'min:1', 'max:5000'],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'max:50'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
