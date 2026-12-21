<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Controllers;

use App\Modules\WebConnector\Http\Resources\SiteCodeBlockResource;
use App\Modules\WebConnector\Models\SiteCodeBlock;
use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Services\MySiteService;
use App\Modules\WebConnector\Services\SiteCodeBlockService;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * /api/v1/admin/web-connector/my-site/code-blocks (web_connector.site_code_block.*):
 * autoservicio del inquilino sobre los bloques de código de SU sitio comercial. La
 * instalación se resuelve de la organización de la sesión (sin id en la URL), así que un
 * inquilino nunca toca el sitio de otro. El código es de terceros y se inyecta VERBATIM
 * solo en el sitio público publicado (nunca en portal, carrito ni panel).
 */
final class MySiteCodeBlockController
{
    public function __construct(
        private readonly MySiteService $site,
        private readonly SiteCodeBlockService $blocks,
    ) {}

    public function index(): JsonResource
    {
        return SiteCodeBlockResource::collection($this->blocks->listFor($this->installOrFail()));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatePayload($request);
        $block = $this->blocks->create($this->installOrFail(), $data);

        return (new SiteCodeBlockResource($block))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): SiteCodeBlockResource
    {
        $install = $this->installOrFail();
        $block = $this->blockOrFail($install, $id);
        $data = $this->validatePayload($request, partial: true);
        VersionGuard::check($block, (int) $data['version']);

        return new SiteCodeBlockResource($this->blocks->update($block, $data));
    }

    public function destroy(Request $request, string $id): Response
    {
        $install = $this->installOrFail();
        $block = $this->blockOrFail($install, $id);
        $data = $request->validate(['version' => ['required', 'integer']]);
        VersionGuard::check($block, (int) $data['version']);
        $this->blocks->delete($block);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function validatePayload(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'version' => [$partial ? 'required' : 'sometimes', 'integer'],
            'name' => [$req, 'string', 'max:160'],
            'kind' => [$req, Rule::in(SiteCodeBlock::KINDS)],
            'placement' => [$req, Rule::in(SiteCodeBlock::PLACEMENTS)],
            'position' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'code' => [$req, 'string', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    private function installOrFail(): SiteTemplateInstall
    {
        $install = $this->site->currentInstall();
        if ($install === null) {
            throw ProblemException::notFound();
        }

        return $install;
    }

    private function blockOrFail(SiteTemplateInstall $install, string $id): SiteCodeBlock
    {
        $block = SiteCodeBlock::query()
            ->where('site_template_install_id', $install->id)
            ->find($id);
        if ($block === null) {
            throw ProblemException::notFound();
        }

        return $block;
    }
}
