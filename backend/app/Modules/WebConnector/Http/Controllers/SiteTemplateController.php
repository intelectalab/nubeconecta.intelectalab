<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Controllers;

use App\Modules\WebConnector\Http\Resources\SiteTemplateResource;
use App\Modules\WebConnector\Models\SiteTemplate;
use App\Modules\WebConnector\Models\SiteTemplateVersion;
use App\Modules\WebConnector\Services\SiteTemplateService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * /api/v1/admin/web-connector/site-templates (web_connector.site_template*): biblioteca
 * de plantillas de sitio WordPress por segmento y sus versiones (M-WCN §15). El diseño
 * sube versiones con manifiesto; el administrador publica (una sola vigente por plantilla).
 */
final class SiteTemplateController
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SiteTemplateService $templates,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = SiteTemplate::query()->with('versions')->withCount('versions');
        foreach (['segment', 'status'] as $column) {
            $value = $request->input("filter.{$column}");
            if (is_string($value) && $value !== '') {
                $query->where($column, $value);
            }
        }

        return CursorPagination::respond($query, $request, ['created_at', 'name', 'segment', 'sort_order'], SiteTemplateResource::class);
    }

    public function show(string $id): SiteTemplateResource
    {
        return new SiteTemplateResource(SiteTemplate::query()->with('versions')->findOrFail($id));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'],
            'name' => ['required', 'string', 'max:160'],
            'segment' => ['required', Rule::in(SiteTemplate::SEGMENTS)],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ]);
        $this->assertUniqueCode($data['code'], null);

        $tpl = DB::transaction(function () use ($data): SiteTemplate {
            $tpl = new SiteTemplate;
            $tpl->forceFill([
                'code' => $data['code'],
                'name' => $data['name'],
                'segment' => $data['segment'],
                'description' => $data['description'] ?? null,
                'sort_order' => $data['sort_order'] ?? 0,
            ])->save();
            $this->audit->record('site_template.created', 'site_template', $tpl->id, null, $tpl->attributesToArray(), ['code' => $tpl->code]);

            return $tpl;
        });

        return (new SiteTemplateResource($tpl->load('versions')))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): SiteTemplateResource
    {
        $tpl = SiteTemplate::query()->findOrFail($id);
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'name' => ['sometimes', 'string', 'max:160'],
            'segment' => ['sometimes', Rule::in(SiteTemplate::SEGMENTS)],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'status' => ['sometimes', Rule::in(['published', 'retired'])],
        ]);

        DB::transaction(function () use ($tpl, $data): void {
            VersionGuard::check($tpl, $data['version']);
            $before = $tpl->attributesToArray();
            $tpl->forceFill(array_intersect_key($data, array_flip(['name', 'segment', 'description', 'sort_order', 'status'])))->save();
            $this->audit->record('site_template.updated', 'site_template', $tpl->id, $before, $tpl->refresh()->attributesToArray());
        });

        return new SiteTemplateResource($tpl->load('versions'));
    }

    public function destroy(string $id): JsonResponse
    {
        $tpl = SiteTemplate::query()->findOrFail($id);
        DB::transaction(function () use ($tpl): void {
            $tpl->delete();
            $this->audit->record('site_template.deleted', 'site_template', $tpl->id, $tpl->attributesToArray(), null);
        });

        return response()->json(status: 204);
    }

    public function storeVersion(Request $request, string $id): JsonResponse
    {
        $tpl = SiteTemplate::query()->findOrFail($id);
        $data = $request->validate([
            'version_label' => ['required', 'string', 'max:60'],
            'manifest' => ['sometimes', 'array'],
            'package_file_id' => ['nullable', 'uuid'],
            'changelog' => ['nullable', 'string', 'max:4000'],
        ]);
        $this->assertUniqueLabel($tpl->id, $data['version_label'], null);

        $ver = DB::transaction(function () use ($tpl, $data): SiteTemplateVersion {
            $ver = new SiteTemplateVersion;
            $ver->forceFill([
                'site_template_id' => $tpl->id,
                'version_label' => $data['version_label'],
                'manifest' => $data['manifest'] ?? [],
                'package_file_id' => $data['package_file_id'] ?? null,
                'changelog' => $data['changelog'] ?? null,
                'status' => 'draft',
            ])->save();
            $this->audit->record('site_template.version_drafted', 'site_template', $tpl->id, null, ['version_id' => $ver->id]);

            return $ver;
        });

        return (new SiteTemplateResource($tpl->load('versions')))->additional(['meta' => ['version_id' => $ver->id]])->response()->setStatusCode(201);
    }

    public function updateVersion(Request $request, string $id, string $vid): SiteTemplateResource
    {
        $tpl = SiteTemplate::query()->findOrFail($id);
        $ver = SiteTemplateVersion::query()->where('site_template_id', $tpl->id)->findOrFail($vid);
        if ($ver->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Solo se editan versiones en borrador.']]);
        }
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'version_label' => ['sometimes', 'string', 'max:60'],
            'manifest' => ['sometimes', 'array'],
            'package_file_id' => ['nullable', 'uuid'],
            'changelog' => ['nullable', 'string', 'max:4000'],
        ]);
        if (isset($data['version_label'])) {
            $this->assertUniqueLabel($tpl->id, $data['version_label'], $ver->id);
        }

        DB::transaction(function () use ($ver, $data, $tpl): void {
            VersionGuard::check($ver, $data['version']);
            $ver->forceFill(array_intersect_key($data, array_flip(['version_label', 'manifest', 'package_file_id', 'changelog'])))->save();
            $this->audit->record('site_template.version_updated', 'site_template', $tpl->id, null, ['version_id' => $ver->id]);
        });

        return new SiteTemplateResource($tpl->load('versions'));
    }

    public function destroyVersion(string $id, string $vid): JsonResponse
    {
        $tpl = SiteTemplate::query()->findOrFail($id);
        $ver = SiteTemplateVersion::query()->where('site_template_id', $tpl->id)->findOrFail($vid);
        if ($ver->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Solo se eliminan versiones en borrador.']]);
        }
        DB::transaction(function () use ($ver, $tpl): void {
            $ver->delete();
            $this->audit->record('site_template.version_deleted', 'site_template', $tpl->id, ['version_id' => $ver->id], null);
        });

        return response()->json(status: 204);
    }

    /** Publica un borrador de versión (web_connector.site_template_version.approve). */
    public function publishVersion(Request $request, string $id, string $vid): SiteTemplateResource
    {
        $tpl = SiteTemplate::query()->findOrFail($id);
        $ver = SiteTemplateVersion::query()->where('site_template_id', $tpl->id)->findOrFail($vid);
        $request->validate(['version' => ['required', 'integer']]);
        VersionGuard::check($ver, (int) $request->input('version'));
        $this->templates->publishVersion($ver);

        return new SiteTemplateResource($tpl->refresh()->load('versions'));
    }

    private function assertUniqueCode(string $code, ?string $ignoreId): void
    {
        $taken = SiteTemplate::query()->where('code', $code)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['code' => ['Ya existe una plantilla con ese código.']]);
        }
    }

    private function assertUniqueLabel(string $templateId, string $label, ?string $ignoreId): void
    {
        $taken = SiteTemplateVersion::query()->where('site_template_id', $templateId)->where('version_label', $label)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['version_label' => ['Ya existe una versión con esa etiqueta.']]);
        }
    }
}
