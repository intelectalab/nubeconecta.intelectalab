<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bloque de código de terceros del sitio comercial del inquilino (tabla
 * `site_code_blocks`): analítica, píxel, chat, verificación de dominio o CSS puntual.
 * Se inyecta VERBATIM (no se sanea: un píxel no se puede sanear) y SOLO en el sitio
 * público publicado del inquilino; nunca en el portal, el carrito ni el panel, que por
 * contrato no cargan terceros. La seguridad la dan el permiso, la auditoría, el
 * interruptor `is_active` y que cada bloque pertenece a la propia instalación del
 * inquilino (aislamiento por `organization_id`).
 */
class SiteCodeBlock extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const KINDS = ['javascript', 'css'];

    public const PLACEMENTS = ['head', 'body_end'];

    protected $table = 'site_code_blocks';

    protected $fillable = [
        'site_template_install_id', 'name', 'kind', 'placement', 'position', 'code', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_active' => 'boolean',
            'version' => 'integer',
        ];
    }

    public function install(): BelongsTo
    {
        return $this->belongsTo(SiteTemplateInstall::class, 'site_template_install_id');
    }
}
