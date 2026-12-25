<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Http\Controllers;

use App\Modules\Dashboard\Models\KpiTarget;
use App\Modules\Dashboard\Services\KpiCatalog;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * /api/v1/admin/kpi-targets: metas de los indicadores (docs/14). El indicador se nombra por
 * `kpi_definition_id` o, para no obligar al panel a conocer los UUID, por `kpi_code` (KPI-FIN-01).
 */
final class KpiTargetController
{
    public function __construct(private readonly CurrentOrganization $organization, private readonly AuditLogger $audit, private readonly KpiCatalog $catalog) {}

    public function index(Request $request): JsonResponse
    {
        $filter = $request->validate([
            'filter.period_type' => ['sometimes', Rule::in(['month', 'quarter', 'year'])], 'filter.period_start' => ['sometimes', 'date_format:Y-m-d'], 'filter.brand_id' => ['sometimes', 'uuid'],
        ])['filter'] ?? [];
        $query = KpiTarget::query()->orderByDesc('period_start')->orderBy('id');
        foreach ($filter as $column => $value) {
            $query->where($column, $value);
        }

        // Un indicador tiene como mucho una meta por marca y periodo: con el tope basta para un año completo.
        return response()->json(['data' => $this->present($query->limit(500)->get()->all())]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kpi_definition_id' => ['required_without:kpi_code', 'uuid'], 'kpi_code' => ['required_without:kpi_definition_id', 'string', 'max:40'],
            'brand_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('brands', 'id')->where('organization_id', $this->organization->id())->whereNull('deleted_at')],
            'period_type' => ['required', Rule::in(['month', 'quarter', 'year'])], 'period_start' => ['required', 'date_format:Y-m-d'],
        ] + $this->valueRules());
        $definition = $this->definition($data);
        $start = Carbon::parse($data['period_start']);
        $expected = match ($data['period_type']) {
            'quarter' => $start->copy()->firstOfQuarter(), 'year' => $start->copy()->startOfYear(), default => $start->copy()->startOfMonth(),
        };
        if (! $start->isSameDay($expected)) {
            throw ProblemException::validation(['period_start' => ['Debe ser el primer día del periodo.']]);
        }

        try {
            $target = DB::transaction(function () use ($data, $definition): KpiTarget {
                $target = (new KpiTarget)->forceFill([
                    'kpi_definition_id' => $definition->id, 'brand_id' => $data['brand_id'] ?? null, 'period_type' => $data['period_type'],
                    'period_start' => $data['period_start'], 'notes' => $data['notes'] ?? null,
                ] + $this->amounts($data, $definition->unit));
                $target->save();
                $this->audit->record('kpi_target.created', 'kpi_target', $target->id, null, $target->refresh()->attributesToArray(), ['kpi_code' => $definition->code]);

                return $target;
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                throw new ProblemException(409, 'conflict', 'Ya existe una meta para ese indicador, marca y periodo.');
            }
            throw $exception;
        }

        return response()->json(['data' => $this->present([$target])[0]], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['version' => ['required', 'integer']] + $this->valueRules());
        $target = DB::transaction(function () use ($id, $data): KpiTarget {
            $target = KpiTarget::query()->lockForUpdate()->findOrFail($id);
            VersionGuard::check($target, $data['version']);
            $before = $target->attributesToArray();
            $unit = (string) DB::table('kpi_definitions')->where('id', $target->kpi_definition_id)->value('unit');
            $target->forceFill($this->amounts($data, $unit) + (array_key_exists('notes', $data) ? ['notes' => $data['notes']] : []))->save();
            $this->audit->record('kpi_target.updated', 'kpi_target', $target->id, $before, $target->refresh()->attributesToArray());

            return $target;
        });

        return response()->json(['data' => $this->present([$target])[0]]);
    }

    public function destroy(string $id): Response
    {
        DB::transaction(function () use ($id): void {
            $target = KpiTarget::query()->findOrFail($id);
            $before = $target->attributesToArray();
            $target->delete();
            $this->audit->record('kpi_target.deleted', 'kpi_target', $id, $before, null);
        });

        return response()->noContent();
    }

    /** @return array<string, list<mixed>> */
    private function valueRules(): array
    {
        return [
            'target_value' => ['required_without:target', 'numeric', 'min:0', 'max:99999999999'], 'target' => ['required_without:target_value', 'array'],
            'target.amount_minor' => ['required_with:target', 'integer', 'min:0'], 'target.currency' => ['required_with:target', Rule::in(['PEN', 'USD'])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /** @param array<string, mixed> $data */
    private function definition(array $data): object
    {
        $find = fn (): ?object => DB::table('kpi_definitions')->where('organization_id', $this->organization->id())
            ->where(isset($data['kpi_definition_id']) ? 'id' : 'code', $data['kpi_definition_id'] ?? $data['kpi_code'])->first(['id', 'code', 'unit']);
        $definition = $find();
        if ($definition === null && isset($data['kpi_code'])) {
            // Las definiciones las siembra el cálculo nocturno; una organización nueva puede fijar metas antes.
            $this->catalog->sync($this->organization->id());
            $definition = $find();
        }

        return $definition ?? throw ProblemException::validation([isset($data['kpi_definition_id']) ? 'kpi_definition_id' : 'kpi_code' => ['El indicador no existe.']]);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function amounts(array $data, string $unit): array
    {
        if ($unit === 'money') {
            return isset($data['target']) ? ['target_minor' => $data['target']['amount_minor'], 'currency' => $data['target']['currency'], 'target_value' => null]
                : throw ProblemException::validation(['target' => ['El indicador es en dinero: indique importe y moneda.']]);
        }
        if (! isset($data['target_value']) || ($unit === 'percent' && $data['target_value'] > 100)) {
            throw ProblemException::validation(['target_value' => [$unit === 'percent' ? 'Indique un porcentaje entre 0 y 100.' : 'Indique la meta en la unidad del indicador.']]);
        }

        return ['target_value' => $data['target_value'], 'target_minor' => null, 'currency' => null];
    }

    /** @param array<int, KpiTarget> $targets @return list<array<string, mixed>> */
    private function present(array $targets): array
    {
        $codes = DB::table('kpi_definitions')->whereIn('id', array_map(fn (KpiTarget $t): string => $t->kpi_definition_id, $targets))->pluck('code', 'id');

        return array_values(array_map(fn (KpiTarget $t): array => [
            'id' => $t->id, 'kpi_definition_id' => $t->kpi_definition_id, 'kpi_code' => $codes[$t->kpi_definition_id] ?? null, 'brand_id' => $t->brand_id,
            'period_type' => $t->period_type, 'period_start' => substr((string) $t->period_start, 0, 10), 'target_value' => $t->target_value,
            'target' => $t->target_minor === null ? null : ['amount_minor' => $t->target_minor, 'currency' => trim((string) $t->currency)],
            'notes' => $t->notes, 'version' => $t->version, 'updated_at' => $t->updated_at,
        ], $targets));
    }
}
