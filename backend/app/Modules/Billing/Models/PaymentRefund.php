<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Reembolso (total o parcial) de un pago (tabla `payment_refunds`). Nace
 * `requested`; la autorización exige MFA reciente (billing.refund.authorize) y
 * fija authorized_by/at. La ejecución por API deja `succeeded` (external_id =
 * id del reembolso en la pasarela) o `failed` (failure_reason). En la franja 1
 * solo se reembolsa el total de un cobro con tarjeta de la pasarela.
 */
class PaymentRefund extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const STATUSES = ['requested', 'processing', 'succeeded', 'failed'];

    protected $table = 'payment_refunds';

    protected $fillable = [];

    protected $attributes = ['version' => 1, 'status' => 'requested'];

    protected function casts(): array
    {
        return [
            'version' => 'integer', 'amount_minor' => 'integer',
            'authorized_at' => 'datetime', 'completed_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
