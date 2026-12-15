<?php

declare(strict_types=1);

namespace App\Modules\Support\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Solicitud del titular de datos personales (Ley 29733): acceso, rectificación,
 * cancelación u oposición (ARCO). Se recibe por el canal de la política de
 * privacidad, abre un ticket interno con plazo legal y no se responde ni se
 * rechaza sin verificar antes la identidad del titular (lo exige el esquema).
 */
class PrivacyRequest extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    protected $table = 'privacy_requests';

    protected $fillable = [
        'brand_id', 'code', 'request_type', 'requester_name', 'requester_email',
        'requester_document_type', 'requester_document_number', 'customer_id', 'detail',
        'status', 'received_at', 'due_at', 'identity_verified_at', 'identity_verified_by',
        'ticket_id', 'response_summary', 'response_file_id', 'answered_at',
    ];

    protected $attributes = ['version' => 1, 'status' => 'received'];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'due_at' => 'datetime',
            'identity_verified_at' => 'datetime',
            'answered_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
