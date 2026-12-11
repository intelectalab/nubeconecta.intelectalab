<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Resources;

use App\Modules\Tenancy\Models\SaasPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Plan tal como lo muestra la web comercial (M-TEN, F1). Solo campos públicos:
 * sin datos internos ni de la organización.
 *
 * @property SaasPlan $resource
 */
final class PublicSaasPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $plan = $this->resource;

        return [
            'code' => $plan->code,
            'name' => $plan->name,
            'audience' => $plan->audience,
            'price_minor' => $plan->price_minor,
            'currency' => $plan->currency,
            'annual_free_months' => $plan->annual_free_months,
            'max_customers' => $plan->max_customers,
            'max_brands' => $plan->max_brands,
            'max_staff_users' => $plan->max_staff_users,
            'features' => $plan->features ?? [],
            'is_featured' => $plan->is_featured,
            'sort_order' => $plan->sort_order,
        ];
    }
}
