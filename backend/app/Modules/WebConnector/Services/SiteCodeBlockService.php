<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\WebConnector\Models\SiteCodeBlock;
use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Collection;

/**
 * Bloques de código del sitio comercial del inquilino (analítica, píxel, chat,
 * verificación de dominio, CSS puntual). CRUD y el ensamblado del HTML que inyecta el
 * render del sitio PÚBLICO publicado. El código se guarda y emite VERBATIM (no se
 * sanea: un píxel no se puede sanear). Nunca se inyecta en el portal, el carrito ni el
 * panel, que por contrato no cargan terceros.
 */
final class SiteCodeBlockService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return Collection<int, SiteCodeBlock> */
    public function listFor(SiteTemplateInstall $install): Collection
    {
        return SiteCodeBlock::query()
            ->where('site_template_install_id', $install->id)
            ->orderBy('placement')->orderBy('position')->orderBy('created_at')
            ->get();
    }

    /** @param array{name:string,kind:string,placement:string,position?:int,code:string,is_active?:bool} $data */
    public function create(SiteTemplateInstall $install, array $data): SiteCodeBlock
    {
        $block = new SiteCodeBlock;
        $block->forceFill([
            'site_template_install_id' => $install->id,
            'name' => $data['name'],
            'kind' => $data['kind'],
            'placement' => $data['placement'],
            'position' => $data['position'] ?? 0,
            'code' => $data['code'],
            'is_active' => $data['is_active'] ?? true,
        ])->save();

        $this->audit->record('site_code_block.created', 'site_code_block', $block->id, null, $this->summary($block));

        return $block->refresh();
    }

    /** @param array<string,mixed> $data */
    public function update(SiteCodeBlock $block, array $data): SiteCodeBlock
    {
        $before = $this->summary($block);
        $block->fill(array_intersect_key($data, array_flip(['name', 'kind', 'placement', 'position', 'code', 'is_active'])));
        if ($block->isDirty()) {
            $block->save();
            $this->audit->record('site_code_block.updated', 'site_code_block', $block->id, $before, $this->summary($block));
        }

        return $block->refresh();
    }

    public function delete(SiteCodeBlock $block): void
    {
        $before = $this->summary($block);
        $block->delete();
        $this->audit->record('site_code_block.deleted', 'site_code_block', $block->id, $before, null);
    }

    /**
     * HTML a inyectar en el sitio PÚBLICO, por ubicación, solo de los bloques activos.
     *
     * @return array{head:string, body_end:string, has_blocks:bool}
     */
    public function renderedFor(SiteTemplateInstall $install): array
    {
        $blocks = SiteCodeBlock::query()->withoutGlobalScope('organization')
            ->where('organization_id', $install->organization_id)
            ->where('site_template_install_id', $install->id)
            ->where('is_active', true)
            ->orderBy('position')->orderBy('created_at')
            ->get();

        $head = [];
        $bodyEnd = [];
        foreach ($blocks as $block) {
            $html = $this->wrap($block);
            if ($block->placement === 'head') {
                $head[] = $html;
            } else {
                $bodyEnd[] = $html;
            }
        }

        return [
            'head' => implode("\n", $head),
            'body_end' => implode("\n", $bodyEnd),
            'has_blocks' => $blocks->isNotEmpty(),
        ];
    }

    /**
     * Envuelve el código según su tipo si el revendedor no puso etiquetas; si ya pegó
     * `<script>`/`<style>` (u otra etiqueta), se respeta tal cual (igual que el panel de
     * origen). No se sanea: es código de terceros a propósito.
     */
    private function wrap(SiteCodeBlock $block): string
    {
        $code = trim($block->code);
        if ($code === '') {
            return '';
        }
        if (str_contains($code, '<')) {
            return $code;
        }

        return $block->kind === 'css'
            ? "<style>\n{$code}\n</style>"
            : "<script>\n{$code}\n</script>";
    }

    /** @return array<string,mixed> */
    private function summary(SiteCodeBlock $block): array
    {
        return [
            'name' => $block->name,
            'kind' => $block->kind,
            'placement' => $block->placement,
            'position' => $block->position,
            'is_active' => $block->is_active,
        ];
    }
}
