<?php

declare(strict_types=1);

namespace App\Modules\Services\Http\Resources;

use App\Modules\Services\Models\ServiceRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Solicitud del cliente. En el portal no salen el error interno ni la tarea: lo que atiende el personal
 * se muestra como «en proceso».
 *
 * @property ServiceRequest $resource
 */
class ServiceRequestResource extends JsonResource
{
    protected bool $portal = false;

    public function toArray(Request $request): array
    {
        $r = $this->resource;
        $plan = static fn ($p): ?array => $p === null ? null : ['id' => $p->id, 'name' => trim(($p->product?->name ?? '').' · '.$p->name, ' ·')];
        $data = [
            'id' => $r->id, 'service_id' => $r->service_id, 'type' => $r->type, 'status' => $this->portal && $r->status === 'needs_attention' ? 'applying' : $r->status,
            'direction' => $r->direction, 'from_plan' => $plan($r->fromPlan), 'to_plan' => $plan($r->toPlan), 'currency' => $r->currency === null ? null : trim($r->currency),
            'difference_minor' => $r->difference_minor, 'new_price_minor' => $r->new_price_minor, 'effective_on' => $r->effective_on?->toDateString(),
            'reason' => $r->reason, 'resolution_note' => $r->resolution_note, 'created_at' => $r->created_at?->toIso8601String(), 'completed_at' => $r->completed_at?->toIso8601String(),
        ];
        if ($this->portal) {
            return $data + ['can_cancel' => in_array($r->status, ['requested', 'pending_payment', 'scheduled'], true)];
        }

        return $data + [
            'last_error' => $r->last_error, 'invoice_id' => $r->invoice_id, 'version' => $r->version,
            'service' => $r->service === null ? null : ['id' => $r->service->id, 'code' => $r->service->code, 'label' => $r->service->label, 'status' => $r->service->status],
            'customer' => $r->customer === null ? null : ['id' => $r->customer->id, 'name' => $r->customer->trade_name ?: $r->customer->legal_name],
        ];
    }
}
