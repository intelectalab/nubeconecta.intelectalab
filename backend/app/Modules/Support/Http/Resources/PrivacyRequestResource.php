<?php

declare(strict_types=1);

namespace App\Modules\Support\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PrivacyRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'brand_id' => $this->brand_id,
            'code' => $this->code,
            'request_type' => $this->request_type,
            'requester_name' => $this->requester_name,
            'requester_email' => $this->requester_email,
            'requester_document_type' => $this->requester_document_type,
            'requester_document_number' => $this->requester_document_number,
            'customer_id' => $this->customer_id,
            'detail' => $this->detail,
            'status' => $this->status,
            'received_at' => $this->received_at,
            'due_at' => $this->due_at,
            'identity_verified_at' => $this->identity_verified_at,
            'identity_verified_by' => $this->identity_verified_by,
            'ticket_id' => $this->ticket_id,
            'response_summary' => $this->response_summary,
            'response_file_id' => $this->response_file_id,
            'answered_at' => $this->answered_at,
            'version' => $this->version,
        ];
    }
}
