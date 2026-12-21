<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Resources;

use App\Modules\Work\Models\WorkMilestone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property WorkMilestone $resource */
final class WorkMilestoneResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $m = $this->resource;
        $data = $m->makeHidden(['amount_minor', 'currency'])->toArray();
        $data['amount'] = ['amount_minor' => (int) $m->amount_minor, 'currency' => $m->currency === null ? null : trim($m->currency)];

        return $data;
    }
}
