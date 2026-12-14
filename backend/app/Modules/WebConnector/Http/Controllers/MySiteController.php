<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Controllers;

use App\Modules\WebConnector\Http\Resources\MySiteResource;
use App\Modules\WebConnector\Services\MySiteService;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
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

        return ['install' => $install, 'version' => $version, 'schema' => $this->site->schema($version)];
    }
}
