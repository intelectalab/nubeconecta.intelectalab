<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Models\PersonalAccessToken;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PersonalAccessToken
 *
 * Lista blanca del token de API. El valor en claro (`plain_text_token`) solo
 * aparece en la respuesta de creación; nunca se guarda ni se vuelve a mostrar.
 */
final class ApiTokenResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $abilities = $this->abilities;

        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'name' => $this->name,
            'customer_id' => $this->customer_id,
            'abilities' => is_array($abilities) ? array_values($abilities) : [],
            'last_used_at' => optional($this->last_used_at)->toIso8601String(),
            'expires_at' => optional($this->expires_at)->toIso8601String(),
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
            // Solo presente tras crear (lo fija el controlador); nunca se persiste.
            'plain_text_token' => $this->when($this->plain_text_token !== null, fn () => $this->plain_text_token),
        ];
    }
}
