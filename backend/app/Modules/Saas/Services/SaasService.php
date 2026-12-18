<?php

declare(strict_types=1);

namespace App\Modules\Saas\Services;

use App\Modules\Saas\Models\SaasInstance;
use App\Modules\Saas\Models\SaasPlatform;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Fase 1 de SAA: registro manual de plataformas e instancias. El estado no se edita por PATCH y el
 * aprovisionamiento real de una plataforma queda como tarea asistida (fase 2).
 */
final class SaasService
{
    private const PLATFORM_FIELDS = ['code', 'name', 'product_kind', 'cloud_project_id', 'server_id', 'cost_allocation_method', 'base_version', 'owner_user_id'];
    private const INSTANCE_FIELDS = ['saas_platform_id', 'service_id', 'customer_id', 'resource_id', 'product_kind', 'url', 'domain_id', 'server_id', 'hosting_account_id', 'app_version', 'users_limit', 'users_active', 'storage_limit_mb', 'storage_used_mb', 'plugins', 'renewal_date', 'institution'];

    public function __construct(private readonly AuditLogger $audit, private readonly CurrentOrganization $organization) {}

    private function exists(string $table, bool $soft = false): \Illuminate\Validation\Rules\Exists
    {
        $rule = Rule::exists($table, 'id')->where('organization_id', $this->organization->id());
        return $soft ? $rule->whereNull('deleted_at') : $rule;
    }

    public function platformRules(bool $updating = false): array
    {
        $req = $updating ? 'sometimes' : 'required';
        $code = Rule::unique('saas_platforms', 'code')->where('organization_id', $this->organization->id());
        if ($updating) { $code->ignore(request()->route('id')); }
        return ($updating ? ['version' => ['required', 'integer']] : []) + [
            'code' => [$req, 'string', 'max:64', $code], 'name' => [$req, 'string', 'max:255'],
            'product_kind' => [$req, Rule::in(SaasPlatform::KINDS)],
            'cloud_project_id' => ['sometimes', 'nullable', 'uuid', $this->exists('cloud_projects', true)],
            'server_id' => ['sometimes', 'nullable', 'uuid', $this->exists('servers')],
            'cost_allocation_method' => ['sometimes', Rule::in(SaasPlatform::ALLOCATION)],
            'base_version' => ['sometimes', 'nullable', 'string', 'max:64'],
            'owner_user_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('users', 'id')],
        ];
    }

    public function instanceRules(bool $updating = false): array
    {
        $req = $updating ? 'sometimes' : 'required';
        return ($updating ? ['version' => ['required', 'integer']] : []) + [
            'saas_platform_id' => ['sometimes', 'nullable', 'uuid', $this->exists('saas_platforms')],
            'service_id' => [$req, 'uuid', $this->exists('services')],
            'customer_id' => [$req, 'uuid', $this->exists('customers', true)],
            'resource_id' => ['sometimes', 'nullable', 'uuid', $this->exists('resources', true)],
            'product_kind' => [$req, Rule::in(SaasPlatform::KINDS)],
            'url' => [$req, 'string', 'max:2048'],
            'domain_id' => ['sometimes', 'nullable', 'uuid', $this->exists('domains', true)],
            'server_id' => ['sometimes', 'nullable', 'uuid', $this->exists('servers')],
            'hosting_account_id' => ['sometimes', 'nullable', 'uuid', $this->exists('hosting_accounts')],
            'app_version' => ['sometimes', 'nullable', 'string', 'max:64'],
            'users_limit' => ['sometimes', 'nullable', 'integer', 'min:0'], 'users_active' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'storage_limit_mb' => ['sometimes', 'nullable', 'integer', 'min:0'], 'storage_used_mb' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'plugins' => ['sometimes', 'array'], 'renewal_date' => ['sometimes', 'nullable', 'date'],
            'institution' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function createPlatform(array $data): SaasPlatform
    {
        return DB::transaction(function () use ($data): SaasPlatform {
            $m = new SaasPlatform; $m->forceFill(array_intersect_key($data, array_flip(self::PLATFORM_FIELDS)))->save();
            $this->audit->record('saas_platform.created', 'saas_platform', $m->id, null, $m->refresh()->attributesToArray());
            return $m;
        });
    }

    public function updatePlatform(string $id, array $data): SaasPlatform
    {
        return DB::transaction(function () use ($id, $data): SaasPlatform {
            $m = SaasPlatform::query()->lockForUpdate()->findOrFail($id); VersionGuard::check($m, (int) $data['version']);
            $before = $m->attributesToArray(); $m->forceFill(array_intersect_key($data, array_flip(self::PLATFORM_FIELDS)))->save();
            $this->audit->record('saas_platform.updated', 'saas_platform', $m->id, $before, $m->refresh()->attributesToArray());
            return $m;
        });
    }

    public function deletePlatform(string $id, int $version): void
    {
        DB::transaction(function () use ($id, $version): void {
            $m = SaasPlatform::query()->lockForUpdate()->findOrFail($id); VersionGuard::check($m, $version);
            if (SaasInstance::query()->where('saas_platform_id', $id)->exists()) {
                throw ProblemException::validation(['id' => ['La plataforma tiene instancias; elimínalas primero.']]);
            }
            // Las instancias archivadas (soft-deleted) aún referencian la plataforma por FK; se
            // desvinculan (saas_platform_id es NULL = instancia independiente) antes del borrado físico,
            // que si no, choca con saas_instances_saas_platform_id_fkey. El scope de organización aplica.
            SaasInstance::withTrashed()->where('saas_platform_id', $id)->update(['saas_platform_id' => null]);
            $before = $m->attributesToArray(); $m->delete();
            $this->audit->record('saas_platform.deleted', 'saas_platform', $id, $before, ['deleted' => true]);
        });
    }

    public function createInstance(array $data): SaasInstance
    {
        return DB::transaction(function () use ($data): SaasInstance {
            $m = new SaasInstance; $m->forceFill($this->instanceData($data))->save();
            $this->audit->record('saas_instance.created', 'saas_instance', $m->id, null, $m->refresh()->attributesToArray());
            return $m;
        });
    }

    public function updateInstance(string $id, array $data): SaasInstance
    {
        return DB::transaction(function () use ($id, $data): SaasInstance {
            $m = SaasInstance::query()->lockForUpdate()->findOrFail($id); VersionGuard::check($m, (int) $data['version']);
            $before = $m->attributesToArray(); $m->forceFill($this->instanceData($data))->save();
            $this->audit->record('saas_instance.updated', 'saas_instance', $m->id, $before, $m->refresh()->attributesToArray());
            return $m;
        });
    }

    public function deleteInstance(string $id, int $version): void
    {
        DB::transaction(function () use ($id, $version): void {
            $m = SaasInstance::query()->lockForUpdate()->findOrFail($id); VersionGuard::check($m, $version);
            $before = $m->attributesToArray(); $m->delete();
            $this->audit->record('saas_instance.deleted', 'saas_instance', $id, $before, ['deleted' => true]);
        });
    }

    private function instanceData(array $data): array
    {
        $out = array_intersect_key($data, array_flip(self::INSTANCE_FIELDS));
        if (array_key_exists('plugins', $out)) { $out['plugins'] = json_encode($out['plugins']); }
        return $out;
    }
}
