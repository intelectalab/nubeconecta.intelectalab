<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Controllers;

use App\Modules\WebConnector\Http\Resources\SiteTemplateInstallResource;
use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Models\SiteTemplateVersion;
use App\Modules\WebConnector\Services\SiteTemplateService;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Pagination\CursorPagination;
use App\Shared\Settings\SettingsReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * /api/v1/admin/web-connector/site-template-installs (web_connector.site_template_install*):
 * instala una plantilla publicada para una marca con vista previa y la publica con el
 * dominio de la marca (M-WCN §15). Modo manual: el administrador avanza los estados; el
 * aprovisionamiento en vivo contra la red WordPress Multisite es un conector externo.
 */
final class SiteTemplateInstallController
{
    public function __construct(
        private readonly SiteTemplateService $templates,
        private readonly SettingsReader $settings,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = SiteTemplateInstall::query()->with(['brand:id,name', 'templateVersion.template:id,name']);
        foreach (['brand_id', 'status'] as $column) {
            $value = $request->input("filter.{$column}");
            if (is_string($value) && $value !== '') {
                $query->where($column, $value);
            }
        }

        return CursorPagination::respond($query, $request, ['created_at', 'status'], SiteTemplateInstallResource::class);
    }

    public function show(string $id): SiteTemplateInstallResource
    {
        return new SiteTemplateInstallResource(
            SiteTemplateInstall::query()->with(['brand:id,name', 'templateVersion.template:id,name'])->findOrFail($id)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->assertFeatureEnabled();
        $org = app(CurrentOrganization::class)->id();
        $data = $request->validate([
            'brand_id' => ['required', 'uuid', Rule::exists('brands', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'site_template_version_id' => ['required', 'uuid'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);
        $version = SiteTemplateVersion::query()->findOrFail($data['site_template_version_id']);

        $install = $this->templates->createInstall($data['brand_id'], $version, $data['idempotency_key'] ?? null);

        return (new SiteTemplateInstallResource($install->load(['brand:id,name', 'templateVersion.template:id,name'])))
            ->response()->setStatusCode(201);
    }

    /** Avanza el estado en modo manual (provisioning/preview_ready/failed/cancelled). */
    public function update(Request $request, string $id): SiteTemplateInstallResource
    {
        $install = SiteTemplateInstall::query()->findOrFail($id);
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'status' => ['required', Rule::in(['provisioning', 'preview_ready', 'failed', 'cancelled'])],
            'preview_url' => ['nullable', 'url', 'max:500'],
            'steps' => ['sometimes', 'array'],
            'error_message' => ['nullable', 'string', 'max:2000'],
        ]);
        VersionGuard::check($install, $data['version']);

        $install = $this->templates->transition($install, $data['status'], $data);

        return new SiteTemplateInstallResource($install->load(['brand:id,name', 'templateVersion.template:id,name']));
    }

    /** Publica el sitio instalado: crea wp_sites + token (web_connector.site_template_install.approve). */
    public function publish(Request $request, string $id): JsonResponse
    {
        $install = SiteTemplateInstall::query()->findOrFail($id);
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'base_url' => ['required', 'url', 'max:255', 'starts_with:https://'],
            'site_name' => ['required', 'string', 'max:160'],
        ]);
        VersionGuard::check($install, $data['version']);

        $result = $this->templates->publishInstall($install, $data['base_url'], $data['site_name']);

        return (new SiteTemplateInstallResource($result['install']->load(['brand:id,name', 'templateVersion.template:id,name'])))
            ->additional(['meta' => ['wp_site_id' => $result['wp_site']->id, 'token' => $result['token']]])
            ->response()->setStatusCode(201);
    }

    private function assertFeatureEnabled(): void
    {
        if (! $this->settings->bool('web_connector.site_templates.enabled', true)) {
            throw ProblemException::forbidden('Las plantillas de sitio no están habilitadas para este inquilino.');
        }
    }
}
