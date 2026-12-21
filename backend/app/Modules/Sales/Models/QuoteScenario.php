<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Escenario a elegir de una versión de propuesta de proyecto (§30). Informa al cliente: ni su
 * precio ni el consumo estimado del proveedor de nube suman al total de la versión.
 */
class QuoteScenario extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const PERIODS = ['monthly', 'one_time'];

    protected $table = 'quote_scenarios';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'service_amount_minor' => 'integer', 'provider_estimate_min_minor' => 'integer', 'provider_estimate_max_minor' => 'integer',
            'is_recommended' => 'boolean', 'sort_order' => 'integer', 'version' => 'integer',
        ];
    }

    public function quoteVersion(): BelongsTo { return $this->belongsTo(QuoteVersion::class, 'quote_version_id'); }
}
