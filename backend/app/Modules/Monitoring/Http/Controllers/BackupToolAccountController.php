<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Http\Controllers;

use App\Modules\Monitoring\Models\BackupToolAccount;
use App\Modules\Monitoring\Services\BackupSyncService;
use App\Shared\Http\Controllers\ResourceController;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * /api/v1/admin/backup-tool-accounts (monitoring.backup_tool_account.*): enlaza un
 * nodo con su herramienta de respaldos (JetBackup / cPanel) y la credencial de la
 * Bóveda. Con `api_enabled` activo, el sincronizador lee sus respaldos reales; sin
 * él, todo cae a tarea asistida. No se borra: se desactiva (`status = inactive`).
 */
final class BackupToolAccountController extends ResourceController
{
    protected function model(): string
    {
        return BackupToolAccount::class;
    }

    protected function entity(): string
    {
        return 'backup_tool_account';
    }

    protected function rules(Request $request, ?Model $model): array
    {
        $required = $model === null ? 'required' : 'sometimes';
        $org = app(CurrentOrganization::class)->id();

        return [
            'hosting_node_id' => [$required, 'uuid', Rule::exists('hosting_nodes', 'id')->where('organization_id', $org)],
            'tool' => [$required, Rule::in(BackupToolAccount::TOOLS)],
            'provider_account_id' => ['nullable', 'uuid', Rule::exists('provider_accounts', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'api_enabled' => ['sometimes', 'boolean'],
            // `capabilities` es de solo lectura (contrato): lo fija el sistema al sincronizar con la herramienta.
            'status' => ['sometimes', Rule::in(BackupToolAccount::STATUSES)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function sortable(): array
    {
        return ['tool', 'status', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function filters(): array
    {
        return ['hosting_node_id' => 'hosting_node_id', 'tool' => 'tool', 'status' => 'status', 'api_enabled' => 'api_enabled'];
    }

    protected function beforeSave(Model $model, array $data, bool $creating): void
    {
        // Espejo del CHECK de la tabla: habilitar la API exige una credencial de la Bóveda.
        if ($model->api_enabled && $model->provider_account_id === null) {
            throw ValidationException::withMessages(['provider_account_id' => ['Para habilitar la API indica la credencial de la Bóveda (cuenta de proveedor).']]);
        }
    }

    /** POST /{id}/sync: sincroniza ahora los respaldos de esta cuenta (solo lectura). */
    public function sync(string $id, BackupSyncService $service): JsonResponse
    {
        $account = $this->query()->findOrFail($id);
        $result = $service->syncAccount($account);

        return response()->json(['data' => ['account_id' => $account->id] + $result]);
    }
}
