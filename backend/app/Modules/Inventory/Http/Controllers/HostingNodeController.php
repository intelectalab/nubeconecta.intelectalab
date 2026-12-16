<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Inventory\Http\Resources\HostingNodeResource;
use App\Modules\Inventory\Models\HostingAccount;
use App\Modules\Inventory\Models\HostingNode;
use App\Modules\Inventory\Services\HostingNodeService;
use App\Shared\Pagination\CursorPagination;
use App\Shared\Settings\SettingsReader;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class HostingNodeController
{
    public function __construct(private readonly HostingNodeService $nodes) {}

    /** Clientes distintos alojados en el nodo (historia 39), como subconsulta. */
    private function withClients(Builder $query): Builder
    {
        return $query->select('hosting_nodes.*')->selectSub(
            HostingAccount::query()->whereColumn('hosting_node_id', 'hosting_nodes.id')->whereNotNull('customer_id')->select(DB::raw('count(distinct customer_id)')),
            'clients_count',
        );
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['filter.kind' => ['sometimes', Rule::in(['reseller', 'own_vps'])], 'filter.status' => ['sometimes', Rule::in(['active', 'migrating_out', 'retired'])], 'filter.panel' => ['sometimes', Rule::in(['whm', 'plesk', 'other'])], 'filter.accepts_new_accounts' => ['sometimes', 'boolean'], 'q' => ['sometimes', 'nullable', 'string', 'max:100']]);
        $query = $this->withClients(HostingNode::query())->with(['resource', 'server']); foreach (['kind', 'status', 'panel'] as $column) if ($request->exists("filter.$column")) $query->where($column, $request->input("filter.$column"));
        if ($request->exists('filter.accepts_new_accounts')) $query->where('accepts_new_accounts', $request->boolean('filter.accepts_new_accounts'));
        $q = trim((string) $request->query('q', '')); if ($q !== '') $query->where(fn (Builder $w) => $w->where('hostname', 'ilike', "%$q%"));
        return CursorPagination::respond($query, $request, ['created_at', 'hostname', 'kind', 'status'], HostingNodeResource::class);
    }
    /**
     * Recomendación de nodo para un cliente nuevo (historia 42): nodos activos que aceptan
     * cuentas, excluyendo los que superan el umbral crítico, ordenados por capacidad libre
     * (cuentas y disco) y, a igualdad, por menos cuentas en uso (reparte la carga).
     */
    public function recommend(Request $request): AnonymousResourceCollection
    {
        $request->validate(['filter.kind' => ['sometimes', Rule::in(['reseller', 'own_vps'])], 'limit' => ['sometimes', 'integer', 'min:1', 'max:50']]);
        $global = (array) app(SettingsReader::class)->get('inventory.capacity_thresholds', [70, 85, 95]);
        $query = $this->withClients(HostingNode::query())->with(['resource', 'server'])->where('status', 'active')->where('accepts_new_accounts', true);
        if ($request->exists('filter.kind')) $query->where('kind', $request->input('filter.kind'));

        $big = PHP_INT_MAX; // sin límite declarado = capacidad desconocida, va al final del orden por capacidad libre.
        $ranked = $query->get()
            ->map(fn (HostingNode $node) => [$node, $node->capacitySnapshot($global)])
            ->reject(fn (array $pair): bool => $pair[1]['over_critical'])
            ->sort(function (array $a, array $b) use ($big): int {
                [$na, $sa] = $a; [$nb, $sb] = $b;
                return [$sb['accounts_available'] ?? $big, $sb['disk_available_mb'] ?? $big, (int) $na->accounts_used]
                    <=> [$sa['accounts_available'] ?? $big, $sa['disk_available_mb'] ?? $big, (int) $nb->accounts_used];
            })
            ->map(fn (array $pair) => $pair[0])
            ->take((int) $request->integer('limit', 10))
            ->values();

        return HostingNodeResource::collection($ranked);
    }

    public function store(Request $request): JsonResponse { $model = $this->nodes->create($request->validate($this->nodes->rules())); return (new HostingNodeResource($this->withClients(HostingNode::query())->with(['resource', 'server'])->findOrFail($model->id)))->response()->setStatusCode(201); }
    public function show(string $id): HostingNodeResource { return new HostingNodeResource($this->withClients(HostingNode::query())->with(['resource', 'server'])->findOrFail($id)); }
    public function update(Request $request, string $id): HostingNodeResource { $this->nodes->update(HostingNode::query()->findOrFail($id), $request->validate($this->nodes->updateRules())); return new HostingNodeResource($this->withClients(HostingNode::query())->with(['resource', 'server'])->findOrFail($id)); }
    public function destroy(Request $request, string $id): JsonResponse { $data = $request->validate(['version' => ['required', 'integer']]); $this->nodes->delete(HostingNode::query()->findOrFail($id), (int) $data['version']); return response()->json(null, 204); }
}
