<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Tabla canónica `einvoice_submissions`: un intento de envío, consulta o baja por fila. */
class EInvoiceSubmission extends Model
{
    use BelongsToOrganization, HasUuids;

    public const STATUSES = ['queued', 'sent', 'accepted', 'rejected', 'error'];

    public const OPERATIONS = ['issue', 'void', 'status_query', 'resend'];

    protected $table = 'einvoice_submissions';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['attempt' => 'integer', 'version' => 'integer', 'sent_at' => 'datetime', 'responded_at' => 'datetime'];
    }
}
