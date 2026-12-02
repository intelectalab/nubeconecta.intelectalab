<?php

declare(strict_types=1);

namespace App\Modules\Support\Http\Controllers;

use App\Modules\Support\Models\SlaPolicy;
use App\Shared\Http\Controllers\ResourceController;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Http\Resources\ModelResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** /api/v1/admin/sla-policies (helpdesk.sla_policy.*): políticas de SLA y sus tiempos por prioridad. */
final class SlaPolicyController extends ResourceController
{
    protected function model(): string
    {
        return SlaPolicy::class;
    }

    protected function entity(): string
    {
        return 'sla_policy';
    }

    protected function with(): array
    {
        return ['targets'];
    }

    protected function sortable(): array
    {
        return ['name', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function rules(Request $request, ?Model $model): array
    {
        $req = $model === null ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'max:200'],
            'scope_type' => ['sometimes', Rule::in(['global', 'product', 'contract'])],
            'scope_id' => ['sometimes', 'nullable', 'uuid'],
            'business_calendar' => ['sometimes', 'nullable', 'string', 'max:50'],
            'holiday_country' => ['sometimes', 'nullable', 'string', 'size:2'],
            'warn_at_percent' => ['sometimes', 'integer', 'min:1', 'max:99'],
            'alert_recipients' => ['sometimes', 'array'],
            'alert_recipients.*' => ['email'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** PUT …/sla-policies/{id}/targets (helpdesk.sla_target.update): fija los tiempos por prioridad. */
    public function targets(Request $request, string $id): JsonResponse
    {
        $policy = SlaPolicy::query()->findOrFail($id);
        $data = $request->validate([
            'targets' => ['required', 'array', 'min:1'],
            'targets.*.priority' => ['required', Rule::in(['critical', 'high', 'medium', 'low'])],
            'targets.*.first_response_minutes' => ['required', 'integer', 'min:1', 'max:525600'],
            'targets.*.resolution_minutes' => ['required', 'integer', 'min:1', 'max:525600'],
        ]);
        foreach ($data['targets'] as $t) {
            if ((int) $t['resolution_minutes'] < (int) $t['first_response_minutes']) {
                throw ProblemException::validation(['targets' => ['El tiempo de solución no puede ser menor que el de primera respuesta ('.$t['priority'].').']]);
            }
        }

        DB::transaction(function () use ($policy, $data): void {
            foreach ($data['targets'] as $t) {
                $where = ['sla_policy_id' => $policy->id, 'priority' => $t['priority']];
                $exists = DB::table('sla_targets')->where($where)->exists();
                if ($exists) {
                    DB::table('sla_targets')->where($where)->update([
                        'first_response_minutes' => (int) $t['first_response_minutes'],
                        'resolution_minutes' => (int) $t['resolution_minutes'],
                        'updated_at' => now(),
                        'version' => DB::raw('version + 1'),
                    ]);
                } else {
                    DB::table('sla_targets')->insert($where + [
                        'organization_id' => $policy->organization_id,
                        'first_response_minutes' => (int) $t['first_response_minutes'],
                        'resolution_minutes' => (int) $t['resolution_minutes'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
            $this->audit->record('sla_policy.targets_updated', 'sla_policy', $policy->id, null, ['targets' => $data['targets']]);
        });

        return (new ModelResource($policy->load('targets')))->response();
    }
}
