<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Events\PaymentRecorded;
use App\Modules\Billing\Events\PaymentRefunded;
use App\Modules\Billing\Events\PaymentRejected;
use App\Modules\Billing\Events\PaymentReported;
use App\Modules\Billing\Events\PaymentValidated;
use App\Modules\Billing\Events\PaymentVoided;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Models\PaymentRefund;
use App\Modules\Billing\Models\StoredFile;
use App\Modules\Customers\Models\Customer;
use App\Modules\Notifications\Services\UserNotifier;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pagos (M-BIL §4 flujos 4 y 6, docs/03 §3 y §5), franja MVP: registro manual
 * o constancia del portal (`reported`), validación por finanzas que aplica el
 * pago a uno o varios comprobantes (parcial o total), rechazo con motivo y
 * anulación que revierte las aplicaciones. Importes enteros en céntimos; el
 * saldo de cada comprobante = total − aplicaciones de pagos `validated`.
 */
final class PaymentService
{
    public const OPEN_STATUSES = ['issued', 'partially_paid', 'overdue'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ProofStorage $proofs,
    ) {}

    /**
     * @param  array{customer_id: string, payment_method_id: string, amount_minor: int, currency: string, received_at?: ?string, external_id?: ?string, notes?: ?string, allocations?: list<array{invoice_id: string, amount_minor: int}>}  $data
     * @param  'portal'|'sales'|'finance'  $via
     */
    public function record(array $data, ?UploadedFile $proof, string $via, bool $validate): Payment
    {
        $stored = null;
        try {
            $payment = DB::transaction(function () use ($data, $proof, $via, $validate, &$stored): Payment {
                $customer = Customer::query()->findOrFail($data['customer_id']);
                $method = PaymentMethod::query()->find($data['payment_method_id']);
                if ($method === null || ! $method->is_active || $method->kind === 'card_gateway' || ($via === 'portal' && ! $method->acceptsVoucher())) {
                    throw ProblemException::validation(['payment_method_id' => ['El medio de pago no está disponible para registro manual.']]);
                }
                $external = isset($data['external_id']) && trim((string) $data['external_id']) !== '' ? trim((string) $data['external_id']) : null;
                if ($external !== null && ($dup = Payment::query()->where('payment_method_id', $method->id)->where('external_id', $external)->first(['customer_id'])) !== null) {
                    if ($via === 'portal' && $dup->customer_id !== $customer->id) {
                        // Desde el portal no se confirma la existencia de referencias de otros clientes.
                        throw ProblemException::validation(['external_id' => ['No se pudo registrar esa referencia; verifíquela o deje el campo vacío.']]);
                    }
                    throw new ProblemException(409, 'duplicate_reference', 'Ya existe un pago con esa referencia para el mismo medio de pago.', ['external_id' => $external]);
                }
                if ($proof !== null) {
                    $stored = $this->proofs->store($proof);
                }
                $payment = new Payment;
                $payment->forceFill([
                    'customer_id' => $customer->id, 'payment_method_id' => $method->id, 'status' => 'reported',
                    'amount_minor' => (int) $data['amount_minor'], 'currency' => $data['currency'], 'external_id' => $external,
                    'bank_account_id' => $method->bank_account_id, 'proof_file_id' => $stored?->id, 'reported_via' => $via, 'reported_by' => Auth::id(),
                    'received_at' => isset($data['received_at']) ? CarbonImmutable::parse($data['received_at'])->startOfDay() : now(),
                    'notes' => $data['notes'] ?? null,
                ])->save();
                if ($stored !== null) {
                    $stored->forceFill(['attachable_id' => $payment->id])->save();
                }
                $this->saveAllocations($payment, $data['allocations'] ?? []);
                $this->audit->record('payment.reported', 'payment', $payment->id, null, $payment->refresh()->attributesToArray(),
                    ['via' => $via, 'allocations' => $data['allocations'] ?? []], $customer->id);
                if ($validate) {
                    $this->applyValidation($payment);
                }
                $via === 'portal'
                    ? PaymentReported::dispatch($payment->organization_id, $payment->id, $payment->customer_id, $payment->status)
                    : PaymentRecorded::dispatch($payment->organization_id, $payment->id, $payment->customer_id, $payment->status);

                return $payment;
            });
        } catch (Throwable $e) {
            if ($stored instanceof StoredFile) {
                $this->proofs->discard($stored);
            }
            throw $e;
        }

        $this->notifyPending($payment);

        return $payment;
    }

    /** Aviso secundario al personal que puede validar; nunca afecta al registro. */
    private function notifyPending(Payment $payment): void
    {
        if ($payment->status !== 'reported') {
            return;
        }
        try {
            $customer = Customer::query()->find($payment->customer_id, ['id', 'legal_name', 'trade_name']);
            $who = $customer?->trade_name ?: $customer?->legal_name ?: 'cliente';
            $amount = $payment->currency.' '.number_format($payment->amount_minor / 100, 2, '.', ',');
            app(UserNotifier::class)->toPermission($payment->organization_id, 'billing.payment.validate', 'payment.pending', 'Pago por validar',
                "{$amount} de {$who}", '#cobranza/vouchers', Auth::id() ? [(string) Auth::id()] : []);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Cobro confirmado por la pasarela de tarjetas (consulta a su API): se registra
     * validado (reported_via webhook, sin validador humano) y se aplica. Idempotente
     * por (medio, external_id): el mismo cobro externo devuelve el pago ya registrado.
     *
     * @param  list<array{invoice_id: string, amount_minor: int}>  $allocations
     */
    public function recordGatewayPayment(PaymentMethod $method, string $customerId, int $amountMinor, string $currency, string $externalId, int $feeMinor, array $allocations, ?string $notes = null): Payment
    {
        return DB::transaction(function () use ($method, $customerId, $amountMinor, $currency, $externalId, $feeMinor, $allocations, $notes): Payment {
            $existing = Payment::query()->where('payment_method_id', $method->id)->where('external_id', $externalId)->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing;
            }
            $payment = new Payment;
            $payment->forceFill([
                'customer_id' => $customerId, 'payment_method_id' => $method->id, 'status' => 'reported', 'amount_minor' => $amountMinor,
                'currency' => $currency, 'fee_minor' => max(0, $feeMinor), 'external_id' => $externalId, 'bank_account_id' => $method->bank_account_id,
                'reported_via' => 'webhook', 'reported_by' => null, 'received_at' => now(), 'notes' => $notes,
            ])->save();
            $this->saveAllocations($payment, $allocations);
            $this->audit->record('payment.reported', 'payment', $payment->id, null, $payment->refresh()->attributesToArray(),
                ['via' => 'card_gateway', 'allocations' => $allocations], $customerId, ['type' => 'connector', 'id' => null]);
            $this->applyValidation($payment, true);
            PaymentRecorded::dispatch($payment->organization_id, $payment->id, $payment->customer_id, $payment->status);
            PaymentValidated::dispatch($payment->organization_id, $payment->id, $payment->customer_id, $payment->status);

            return $payment;
        });
    }

    /** Aplica a un comprobante un cobro de la pasarela que se registró sin poder aplicarse (RN-BIL-074). */
    public function applyLate(Payment $payment, Invoice $invoice, int $amountMinor): void
    {
        DB::transaction(function () use ($payment, $invoice, $amountMinor): void {
            $payment = $this->lock($payment, null, 'validated', 'aplicar');
            $free = $payment->amount_minor - (int) $payment->allocations()->sum('amount_minor');
            $row = ['invoice_id' => (string) $invoice->id, 'amount_minor' => min($amountMinor, $free)];
            $this->saveAllocations($payment, [$row]);
            $this->audit->record('payment.applied', 'payment', $payment->id, null, $row, ['via' => 'review'], $payment->customer_id, ['type' => 'system', 'id' => null]);
            foreach ($this->lockInvoices([$row['invoice_id']]) as $locked) {
                $this->recalculate($locked);
            }
        });
    }

    /**
     * Finanzas valida un pago `reported` (voucher): aplica las asignaciones propuestas o las que indique.
     * No valida un pago que registró él mismo desde el panel (restricción no_self_validation de roles.json).
     *
     * @param  list<array{invoice_id: string, amount_minor: int}>|null  $allocations
     */
    public function validate(Payment $payment, ?array $allocations, ?int $version): Payment
    {
        return DB::transaction(function () use ($payment, $allocations, $version): Payment {
            $payment = $this->lock($payment, $version, 'reported', 'validar');
            if ($payment->reported_via !== 'portal' && $payment->reported_by !== null && $payment->reported_by === Auth::id()) {
                throw new ProblemException(403, 'self_validation', 'No puede validar un pago que registró usted mismo.');
            }
            // Las asignaciones guardadas al reportar se vuelven a verificar: el comprobante pudo anularse o pagarse mientras tanto.
            $allocations ??= $payment->allocations()->get(['invoice_id', 'amount_minor'])
                ->map(fn (PaymentAllocation $a) => ['invoice_id' => $a->invoice_id, 'amount_minor' => $a->amount_minor])->all();
            $payment->allocations()->delete();
            $this->saveAllocations($payment, $allocations);
            $this->applyValidation($payment);
            PaymentValidated::dispatch($payment->organization_id, $payment->id, $payment->customer_id, $payment->status);

            return $payment;
        });
    }

    public function reject(Payment $payment, string $reason, ?int $version): Payment
    {
        return DB::transaction(function () use ($payment, $reason, $version): Payment {
            $payment = $this->lock($payment, $version, 'reported', 'rechazar');
            $before = $payment->attributesToArray();
            $payment->forceFill(['status' => 'rejected', 'rejection_reason' => $reason] + $this->releaseReference($payment))->save();
            $this->audit->record('payment.rejected', 'payment', $payment->id, $before, $payment->refresh()->attributesToArray(), ['reason' => $reason], $payment->customer_id);
            PaymentRejected::dispatch($payment->organization_id, $payment->id, $payment->customer_id, $payment->status);

            return $payment;
        });
    }

    /** Anulación de un pago validado (registro erróneo): deja de contar y los comprobantes recuperan su saldo. */
    public function void(Payment $payment, string $reason, ?int $version): Payment
    {
        return DB::transaction(function () use ($payment, $reason, $version): Payment {
            $payment = $this->lock($payment, $version, 'validated', 'anular');
            $before = $payment->attributesToArray();
            $payment->forceFill(['status' => 'rejected', 'rejection_reason' => $reason] + $this->releaseReference($payment))->save();
            $invoices = $this->lockInvoices($payment->allocations()->pluck('invoice_id')->all());
            foreach ($invoices as $invoice) {
                $this->recalculate($invoice);
                $this->reconcileCreditNoteExcess($invoice);
            }
            $this->audit->record('payment.voided', 'payment', $payment->id, $before, $payment->refresh()->attributesToArray(),
                ['reason' => $reason, 'reverted' => $payment->allocations()->get(['invoice_id', 'amount_minor'])->toArray()], $payment->customer_id);
            PaymentVoided::dispatch($payment->organization_id, $payment->id, $payment->customer_id, $payment->status);

            return $payment;
        });
    }

    /**
     * Franja 1 del reembolso (fase A, sin red): valida que el pago sea un cobro
     * con tarjeta de la pasarela ya validado y crea la fila `payment_refunds`
     * autorizada (processing) por el importe total. El permiso billing.refund.authorize
     * y el MFA reciente los exige la ruta; aquí se registra quién autoriza.
     */
    public function openRefund(Payment $payment, string $reason, ?int $version): PaymentRefund
    {
        return DB::transaction(function () use ($payment, $reason, $version): PaymentRefund {
            $payment = $this->lock($payment, $version, 'validated', 'reembolsar');
            $method = PaymentMethod::query()->find($payment->payment_method_id);
            if ($method === null || $method->kind !== 'card_gateway' || $payment->external_id === null) {
                throw new ProblemException(409, 'refund_not_supported', 'Solo se reembolsan por la pasarela los cobros con tarjeta ya validados.');
            }
            // Un pago validado solo tiene un reembolso en curso o exitoso a la vez (el total lo deja `refunded`).
            if (PaymentRefund::query()->where('payment_id', $payment->id)->whereIn('status', ['requested', 'processing', 'succeeded'])->exists()) {
                throw new ProblemException(409, 'refund_in_progress', 'Ya hay un reembolso en curso o realizado para este pago.');
            }
            $refund = new PaymentRefund;
            $refund->forceFill([
                'payment_id' => $payment->id, 'amount_minor' => $payment->amount_minor, 'currency' => $payment->currency,
                'status' => 'processing', 'reason' => $reason,
                'requested_by' => Auth::id(), 'authorized_by' => Auth::id(), 'authorized_at' => now(),
            ])->save();
            $this->audit->record('payment.refund_requested', 'payment', $payment->id, null,
                $refund->refresh()->attributesToArray(), ['reason' => $reason], $payment->customer_id);

            return $refund;
        });
    }

    /**
     * Fase C del reembolso: tras llamar a la pasarela, cierra la fila. Si tuvo
     * éxito, el pago pasa a `refunded` (conserva external_id para trazabilidad)
     * y los comprobantes que saldaba recuperan saldo; si falló, queda el motivo.
     *
     * @param  array{status: 'succeeded'|'failed', external_id?: ?string, failure_reason?: ?string}  $result
     */
    public function settleRefund(PaymentRefund $refund, array $result): PaymentRefund
    {
        return DB::transaction(function () use ($refund, $result): PaymentRefund {
            $refund = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);
            if ($refund->status !== 'processing') {
                return $refund; // ya resuelto (reintento)
            }
            $before = $refund->attributesToArray();
            if (($result['status'] ?? 'failed') !== 'succeeded') {
                $refund->forceFill(['status' => 'failed', 'failure_reason' => $result['failure_reason'] ?? 'La pasarela rechazó el reembolso.'])->save();
                $this->audit->record('payment.refund_failed', 'payment', $refund->payment_id, $before, $refund->refresh()->attributesToArray(), [], null);

                return $refund;
            }
            $refund->forceFill(['status' => 'succeeded', 'external_id' => $result['external_id'] ?? null, 'completed_at' => now()])->save();
            $payment = Payment::query()->lockForUpdate()->findOrFail($refund->payment_id);
            if ($payment->status === 'validated') {
                $pBefore = $payment->attributesToArray();
                $payment->forceFill(['status' => 'refunded', 'refunded_at' => now(), 'refund_authorized_by' => $refund->authorized_by])->save();
                foreach ($this->lockInvoices($payment->allocations()->pluck('invoice_id')->all()) as $invoice) {
                    $this->recalculate($invoice);
                    $this->reconcileCreditNoteExcess($invoice);
                }
                $this->audit->record('payment.refunded', 'payment', $payment->id, $pBefore, $payment->refresh()->attributesToArray(),
                    ['refund_id' => $refund->id, 'amount_minor' => $refund->amount_minor], $payment->customer_id);
                PaymentRefunded::dispatch($payment->organization_id, $payment->id, $payment->customer_id, $refund->id, $refund->amount_minor);
            }

            return $refund;
        });
    }

    /**
     * Saldo = total − aplicaciones de pagos validados; estado según docs/03 §3
     * (vencido prevalece hasta saldo cero). Requiere la fila bloqueada.
     *
     * @return bool true si quedó pagado en esta operación
     */
    public function recalculate(Invoice $invoice): bool
    {
        if (! in_array($invoice->status, [...self::OPEN_STATUSES, 'paid'], true)) {
            return false;
        }
        $paid = (int) PaymentAllocation::query()->where('invoice_id', $invoice->id)
            ->whereHas('payment', fn ($q) => $q->where('status', 'validated'))->sum('amount_minor');
        $balance = $invoice->total_minor - $paid;
        if ($balance >= 0) {
            // Las notas de crédito vigentes bajan el saldo sin tocar el total (el excedente ya cobrado es saldo a favor).
            $credited = (int) Invoice::query()->where('references_invoice_id', $invoice->id)->where('type', 'credit_note')
                ->where('status', '!=', 'void')->sum('total_minor');
            $balance = max(0, $balance - $credited);
        }
        if ($balance < 0) {
            throw new ProblemException(409, 'allocation_exceeds_balance', "La aplicación supera el saldo del comprobante {$invoice->fullNumber()}.", ['invoice_id' => $invoice->id]);
        }
        $wasPaid = $invoice->status === 'paid';
        $overdue = $invoice->due_date !== null && $invoice->due_date->toDateString() < now()->toDateString();
        $status = match (true) {
            $balance === 0 => 'paid',
            $overdue => 'overdue',
            $paid > 0 => 'partially_paid',
            default => 'issued',
        };
        if ($status === $invoice->status && $balance === $invoice->balance_minor) {
            return false;
        }
        $before = $invoice->only(['status', 'balance_minor', 'paid_at']);
        $invoice->forceFill(['balance_minor' => $balance, 'status' => $status, 'paid_at' => $status === 'paid' ? ($invoice->paid_at ?? now()) : null])->save();
        $this->audit->record('invoice.balance_updated', 'invoice', $invoice->id, $before, $invoice->only(['status', 'balance_minor', 'paid_at']), [], $invoice->customer_id);
        if ($status === 'paid' && ! $wasPaid) {
            InvoicePaid::dispatch($invoice->organization_id, $invoice->id, $invoice->customer_id);

            return true;
        }

        return false;
    }

    /**
     * Tras revertir un pago (anulación o reembolso), el saldo a favor que una nota de
     * crédito dejó sobre este comprobante deja de estar justificado en la parte que
     * sostenía el pago revertido: si no, el cliente conservaría el saldo a favor Y
     * recuperaría el pago (doble beneficio). Se consume ese excedente con un asiento
     * `debit` en `credit_balances` hasta dejar solo lo que la nota de crédito aún
     * excede al comprobante (`pagos_validados + notas_vigentes − total`), nunca < 0.
     * Requiere el comprobante ya bloqueado (se llama tras `recalculate`).
     */
    private function reconcileCreditNoteExcess(Invoice $invoice): void
    {
        $recorded = (int) DB::table('credit_balances')
            ->where('invoice_id', $invoice->id)
            ->where('source_type', 'credit_note')
            ->selectRaw("coalesce(sum(case when direction = 'credit' then amount_minor else -amount_minor end), 0) as net")
            ->value('net');
        if ($recorded <= 0) {
            return;
        }
        $paid = (int) PaymentAllocation::query()->where('invoice_id', $invoice->id)
            ->whereHas('payment', fn ($q) => $q->where('status', 'validated'))->sum('amount_minor');
        $credited = (int) Invoice::query()->where('references_invoice_id', $invoice->id)->where('type', 'credit_note')
            ->where('status', '!=', 'void')->sum('total_minor');
        $stillJustified = max(0, $paid + $credited - $invoice->total_minor);
        $reverse = $recorded - $stillJustified;
        if ($reverse <= 0) {
            return;
        }
        DB::table('credit_balances')->insert([
            'id' => (string) Str::uuid7(),
            'organization_id' => $invoice->organization_id,
            'customer_id' => $invoice->customer_id,
            'direction' => 'debit',
            'amount_minor' => $reverse,
            'currency' => trim((string) $invoice->currency),
            'source_type' => 'credit_note',
            'source_id' => $invoice->id,
            'invoice_id' => $invoice->id,
            'notes' => 'Reverso de saldo a favor por anulación o reembolso del pago del comprobante '.$invoice->fullNumber(),
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ]);
        $this->audit->record('credit_balance.reversed', 'invoice', $invoice->id, null,
            ['amount_minor' => $reverse, 'currency' => trim((string) $invoice->currency), 'reason' => 'payment_reversed'],
            ['invoice_id' => $invoice->id], $invoice->customer_id);
    }

    /**
     * Un pago rechazado o anulado libera su número de operación (UNIQUE por medio):
     * el cliente puede reenviar la constancia corregida con la misma referencia.
     * La referencia queda en `notes` para trazabilidad.
     *
     * @return array<string, mixed>
     */
    private function releaseReference(Payment $payment): array
    {
        if ($payment->external_id === null) {
            return [];
        }
        $note = "Referencia original: {$payment->external_id}";

        return ['external_id' => null, 'notes' => trim(($payment->notes ? $payment->notes."\n" : '').$note)];
    }

    /** @param bool $byGateway validado por la pasarela: sin validador humano (el usuario en sesión puede ser el cliente del portal) */
    private function applyValidation(Payment $payment, bool $byGateway = false): void
    {
        $before = $payment->attributesToArray();
        $payment->forceFill(['status' => 'validated', 'validated_by' => $byGateway ? null : Auth::id(), 'validated_at' => now(), 'rejection_reason' => null])->save();
        foreach ($this->lockInvoices($payment->allocations()->pluck('invoice_id')->all()) as $invoice) {
            $this->recalculate($invoice);
        }
        $this->audit->record('payment.validated', 'payment', $payment->id, $before, $payment->refresh()->attributesToArray(),
            ['allocations' => $payment->allocations()->get(['invoice_id', 'amount_minor'])->toArray()], $payment->customer_id, $byGateway ? ['type' => 'connector', 'id' => null] : null);
    }

    /**
     * Comprobantes abiertos del mismo cliente y moneda; cada importe ≤ saldo y la suma ≤ importe del pago.
     * El excedente queda sin aplicar (saldo a favor: franja siguiente).
     *
     * @param  list<array{invoice_id: string, amount_minor: int}>  $allocations
     */
    private function saveAllocations(Payment $payment, array $allocations): void
    {
        $errors = [];
        $sum = 0;
        $seen = [];
        $invoices = $this->lockInvoices(array_column($allocations, 'invoice_id'));
        foreach (array_values($allocations) as $i => $row) {
            $invoice = $invoices[$row['invoice_id']] ?? null;
            $amount = (int) $row['amount_minor'];
            if ($invoice === null || $invoice->customer_id !== $payment->customer_id) {
                $errors["allocations.{$i}.invoice_id"] = ['El comprobante no existe o no es del cliente del pago.'];

                continue;
            }
            if (isset($seen[$invoice->id])) {
                $errors["allocations.{$i}.invoice_id"] = ['El comprobante está repetido.'];

                continue;
            }
            $seen[$invoice->id] = true;
            if (! in_array($invoice->status, self::OPEN_STATUSES, true)) {
                $errors["allocations.{$i}.invoice_id"] = ['El comprobante no tiene saldo por cobrar.'];
            } elseif (trim((string) $invoice->currency) !== trim((string) $payment->currency)) {
                $errors["allocations.{$i}.invoice_id"] = ['El comprobante está en otra moneda.'];
            } elseif ($amount < 1 || $amount > $invoice->balance_minor) {
                $errors["allocations.{$i}.amount_minor"] = ['El importe debe ser mayor que cero y no superar el saldo ('.$invoice->balance_minor.').'];
            }
            $sum += $amount;
        }
        if ($errors === [] && $sum > $payment->amount_minor) {
            $errors['allocations'] = ['La suma aplicada supera el importe del pago.'];
        }
        if ($errors !== []) {
            throw ProblemException::validation($errors);
        }
        foreach ($allocations as $row) {
            $allocation = new PaymentAllocation;
            $allocation->forceFill(['payment_id' => $payment->id, 'invoice_id' => $row['invoice_id'], 'amount_minor' => (int) $row['amount_minor'], 'currency' => $payment->currency])->save();
        }
        $payment->unsetRelation('allocations');
    }

    /**
     * Bloquea los comprobantes en orden de id (sin interbloqueos).
     *
     * @param  list<string>  $ids
     * @return array<string, Invoice>
     */
    private function lockInvoices(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => is_string($id) && preg_match('/^[0-9a-f-]{36}$/i', $id) === 1)));
        if ($ids === []) {
            return [];
        }
        sort($ids);

        return Invoice::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id')->all();
    }

    private function lock(Payment $payment, ?int $version, string $expected, string $verb): Payment
    {
        $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
        if ($version !== null) {
            VersionGuard::check($payment, $version);
        }
        if ($payment->status !== $expected) {
            throw new ProblemException(409, 'invalid_transition', "No se puede {$verb} un pago en estado {$payment->status}.", ['status' => $payment->status]);
        }

        return $payment;
    }
}
