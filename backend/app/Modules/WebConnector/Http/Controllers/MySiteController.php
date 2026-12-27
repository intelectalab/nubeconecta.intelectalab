<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Controllers;

use App\Modules\WebConnector\Http\Resources\MySiteResource;
use App\Modules\WebConnector\Services\MySiteService;
use App\Modules\WebConnector\Services\SiteConnection;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/admin/web-connector/my-site (web_connector.my_site.*): autoservicio del
 * inquilino sobre su propio sitio comercial. La instalación se resuelve a partir de la
 * organización de la sesión (sin id en la URL), así que un inquilino nunca puede tocar
 * el sitio de otro. El esquema editable sale del manifiesto de la plantilla.
 */
final class MySiteController
{
    public function __construct(private readonly MySiteService $site) {}

    public function templates(): JsonResponse
    {
        return response()->json(['data' => $this->site->templates()]);
    }

    /** Elegir la primera plantilla o cambiarla. No toca lo publicado. */
    public function chooseTemplate(Request $request): MySiteResource
    {
        $data = $request->validate(['site_template_version_id' => ['required', 'uuid'], 'version' => ['sometimes', 'integer']]);
        $install = $this->site->currentInstall();
        if ($install !== null) {
            VersionGuard::check($install, $data['version'] ?? 0);
        }

        return new MySiteResource($this->compose($this->site->choose($data['site_template_version_id'])));
    }

    public function show(): MySiteResource
    {
        return new MySiteResource($this->resolveOrFail());
    }

    public function saveContent(Request $request): MySiteResource
    {
        $composed = $this->resolveOrFail();
        $install = $composed['install'];

        $data = $request->validate([
            'version' => ['required', 'integer'],
            'content' => ['present', 'array'],
        ]);
        VersionGuard::check($install, $data['version']);

        $install = $this->site->saveContent($install, $data['content']);

        return new MySiteResource($this->compose($install));
    }

    /** Logotipo o foto. Devuelve el id que se guarda en el campo y la dirección para verla. */
    public function uploadImage(Request $request): JsonResponse
    {
        $install = $this->resolveOrFail()['install'];
        $data = $request->validate(['file' => ['required', 'file'], 'use' => ['sometimes', 'in:logo,photo']], ['file.uploaded' => 'La imagen pesa demasiado. Use una más liviana.']);
        $id = $this->site->uploadImage($install, $data['file'], ($data['use'] ?? 'photo') === 'logo');

        return response()->json(['data' => ['id' => $id, 'url' => route('sitio.imagen', ['image' => $id])]], 201);
    }

    public function publish(Request $request): MySiteResource
    {
        $composed = $this->resolveOrFail();
        $install = $composed['install'];

        $data = $request->validate(['version' => ['required', 'integer']]);
        VersionGuard::check($install, $data['version']);

        $install = $this->site->publish($install);

        return new MySiteResource($this->compose($install));
    }

    /** @return array{install:\App\Modules\WebConnector\Models\SiteTemplateInstall,version:?\App\Modules\WebConnector\Models\SiteTemplateVersion,schema:array} */
    private function resolveOrFail(): array
    {
        $install = $this->site->currentInstall();
        if ($install === null) {
            throw ProblemException::notFound();
        }

        return $this->compose($install);
    }

    /** @return array{install:\App\Modules\WebConnector\Models\SiteTemplateInstall,version:?\App\Modules\WebConnector\Models\SiteTemplateVersion,schema:array} */
    private function compose(\App\Modules\WebConnector\Models\SiteTemplateInstall $install): array
    {
        $version = $this->site->version($install);

        return ['install' => $install, 'version' => $version, 'schema' => $this->site->schema($version), 'design' => $this->site->design($version), 'latest' => $this->site->latestVersionId($version), 'url' => app(SiteConnection::class)->url($install)];
    }
}
