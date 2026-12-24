<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Connectors\UnconfiguredEInvoiceConnector;
use App\Modules\Billing\Contracts\EInvoiceConnector;
use App\Modules\Billing\Events\EInvoiceAccepted;
use App\Modules\Billing\Events\EInvoiceRejected;
use App\Modules\Billing\Jobs\StoreEInvoiceFiles;
use App\Modules\Billing\Jobs\SubmitEInvoice;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Notifications\Services\UserNotifier;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Settings\SettingsReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Envío fiscal (docs/03 §máquina fiscal, RN-BIL-021 y RN-BIL-070 a RN-BIL-073).
 *
 * El proveedor nunca se llama con la factura bloqueada: se reserva el intento, se llama
 * y después se aplica la respuesta. Un intento sin respuesta clara se consulta antes de
 * repetirse, y un comprobante fuera de plazo no se envía.
 */
final class EInvoiceService
{
    /** Tiempo en que un intento reservado se considera en curso. */
    private const IN_FLIGHT_SECONDS = 120;

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly AuditLogger $audit,
        private readonly SettingsReader $settings,
        private readonly UserNotifier $notifier,
    ) {}

    /** @return string|null estado del intento, o null si no correspondía enviar */
    public function submit(string $invoiceId, EInvoiceConnector $connector): ?string
    {
        $claim = DB::transaction(function () use ($invoiceId): ?array {
            $invoice = Invoice::query()->lockForUpdate()->find($invoiceId);
            if ($invoice === null || $invoice->status === 'draft' || $invoice->fiscal_status !== 'pending') {
                return null;
            }
            $last = $this->last($invoice->id, ['issue', 'resend']);
            if ($last !== null && $last->status === 'queued' && $last->sent_at !== null && CarbonImmutable::parse($last->sent_at)->gt(now()->subSeconds(self::IN_FLIGHT_SECONDS))) {
                return null; // otro proceso lo está enviando
            }
            if ($this->isLate($invoice)) {
                $this->markLate($invoice);

                return null;
            }

            return [$invoice, $last, $this->open($invoice, $last === null ? 'issue' : 'resend')];
        });
        if ($claim === null) {
            return null;
        }
        [$invoice, $last, $submissionId] = $claim;
        $document = $this->document($invoice, $last?->provider);

        // Con un intento previo sin respuesta clara, primero se pregunta: puede que ya esté enviado.
        $result = null;
        if ($last !== null && in_array($last->status, ['queued', 'sent', 'error'], true) && $last->response_code !== UnconfiguredEInvoiceConnector::CODE) {
            $known = $connector->status($document);
            $result = $known['status'] === 'not_found' ? null : $known;
        }
        $result ??= $connector->submit($document, "invoice:{$invoice->id}:issue");
        $this->apply($invoice->id, $submissionId, $result);

        return $result['status'];
    }

    /** Pregunta por un comprobante o una baja que el proveedor recibió y SUNAT aún no contestó. */
    public function refresh(string $invoiceId, EInvoiceConnector $connector): void
    {
        $invoice = Invoice::query()->find($invoiceId);
        if ($invoice === null) {
            return;
        }
        if (isset($invoice->custom['einvoice']['void_pending'])) {
            $pending = (array) $invoice->custom['einvoice']['void_pending'];
            $result = $connector->status($this->document($invoice), 'void', $pending['reference'] ?? null);
            if (in_array($result['status'], ['accepted', 'rejected', 'not_found'], true)) {
                $this->invoices->settleVoid($invoice->id, (string) ($pending['reason'] ?? ''), $result);
            }

            return;
        }
        $last = $this->last($invoice->id, ['issue', 'resend']);
        if ($invoice->fiscal_status !== 'pending' || $last === null || $last->status !== 'sent') {
            return;
        }
        $result = $connector->status($this->document($invoice, $last->provider));
        if (in_array($result['status'], ['accepted', 'rejected'], true)) {
            $this->apply($invoice->id, (string) $last->id, $result);
        } elseif ($result['status'] === 'not_found') {
            DB::table('einvoice_submissions')->where('id', $last->id)->update(['status' => 'error', 'response_message' => $result['message'], 'updated_at' => now()]);
            SubmitEInvoice::dispatch($invoice->id)->onQueue('billing')->afterCommit();
        }
    }

    /** Reenvío pedido por Finanzas: mismo número (RN-BIL-021). */
    public function retry(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if (! in_array($invoice->fiscal_status, ['pending', 'rejected'], true)) {
                throw new ProblemException(409, 'invalid_transition', 'Solo se reenvía un comprobante pendiente o rechazado.', ['fiscal_status' => $invoice->fiscal_status]);
            }
            if ($this->isLate($invoice)) {
                throw new ProblemException(409, 'einvoice_deadline_passed', 'Pasó el plazo de envío de este comprobante. Consulte con su contador antes de continuar.', ['deadline' => $this->deadline($invoice)?->toDateString()]);
            }
            $before = $invoice->attributesToArray();
            if ($invoice->fiscal_status === 'rejected') {
                $invoice->forceFill(['fiscal_status' => 'pending'])->save();
            }
            $this->audit->record('invoice.einvoice_retried', 'invoice', $invoice->id, $before, $invoice->refresh()->attributesToArray(), [], $invoice->customer_id);
            SubmitEInvoice::dispatch($invoice->id)->onQueue('billing')->afterCommit();
        });
    }

    /** Último día para enviar; null si el ajuste está vacío. */
    public function deadline(Invoice $invoice): ?CarbonImmutable
    {
        $days = $this->settings->get('billing.einvoice.'.($this->isReceipt($invoice) ? 'receipt' : 'invoice').'_deadline_days');

        return ! is_numeric($days) || $invoice->issue_date === null ? null : CarbonImmutable::parse($invoice->issue_date->toDateString())->addDays((int) $days);
    }

    public function isLate(Invoice $invoice): bool
    {
        $deadline = $this->deadline($invoice);

        return $deadline !== null && CarbonImmutable::parse(now()->toDateString())->gt($deadline);
    }

    public function notifyFinance(Invoice $invoice, string $type, string $title, string $body): void
    {
        $this->notifier->toPermission((string) $invoice->organization_id, 'billing.invoice.issue', $type, $title, $body, '#facturas/'.$invoice->id);
    }

    /** Una nota sigue el plazo del comprobante que corrige. */
    private function isReceipt(Invoice $invoice): bool
    {
        $type = in_array($invoice->type, ['credit_note', 'debit_note'], true) ? Invoice::query()->whereKey($invoice->references_invoice_id)->value('type') : $invoice->type;

        return $type === 'receipt';
    }

    /** @return array<string, mixed> */
    private function document(Invoice $invoice, ?string $provider = null): array
    {
        return $this->invoices->document($invoice) + ['einvoice_provider' => $provider ?? ($invoice->custom['einvoice']['provider'] ?? null)];
    }

    /** @param list<string> $operations */
    private function last(string $invoiceId, array $operations): ?object
    {
        return DB::table('einvoice_submissions')->where('invoice_id', $invoiceId)->whereIn('operation', $operations)
            ->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    private function open(Invoice $invoice, string $operation): string
    {
        $id = (string) Str::uuid7();
        $attempt = (int) DB::table('einvoice_submissions')->where('invoice_id', $invoice->id)->where('operation', $operation)->max('attempt') + 1;
        DB::table('einvoice_submissions')->insert([
            'id' => $id, 'organization_id' => $invoice->organization_id, 'invoice_id' => $invoice->id, 'provider' => 'einvoice',
            'operation' => $operation, 'attempt' => $attempt, 'status' => 'queued', 'sent_at' => now(), 'created_by' => Auth::id(),
        ]);

        return $id;
    }

    /** @param array<string, mixed> $result */
    private function apply(string $invoiceId, string $submissionId, array $result): void
    {
        DB::transaction(function () use ($invoiceId, $submissionId, $result): void {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoiceId);
            $status = $result['status'];
            DB::table('einvoice_submissions')->where('id', $submissionId)->update([
                'provider' => $result['provider'], 'status' => ['pending' => 'sent', 'not_found' => 'error'][$status] ?? $status,
                'provider_reference' => $result['reference'], 'response_code' => $result['code'], 'response_message' => $result['message'],
                'responded_at' => now(), 'updated_at' => now(),
            ]);
            if ($invoice->fiscal_status !== 'pending') {
                return; // otro proceso ya aplicó la respuesta
            }
            $before = $invoice->attributesToArray();
            $final = in_array($status, ['accepted', 'rejected'], true);
            $einvoice = [
                'provider' => $result['provider'], 'reference' => $result['reference'], 'code' => $result['code'], 'message' => $result['message'],
                'cdr' => $result['cdr'], 'simulated' => $result['simulated'], 'links' => array_filter((array) ($result['files'] ?? [])),
            ];
            $invoice->forceFill(['custom' => array_merge($invoice->custom ?? [], ['einvoice' => $einvoice])] + ($final ? ['fiscal_status' => $status] : []))->save();
            if (! $final) {
                return;
            }
            $this->audit->record('invoice.einvoice_'.$status, 'invoice', $invoice->id, $before, $invoice->refresh()->attributesToArray(),
                ['provider' => $result['provider'], 'code' => $result['code'], 'simulated' => $result['simulated']], $invoice->customer_id, ['type' => 'connector', 'id' => null]);
            if ($status === 'accepted') {
                EInvoiceAccepted::dispatch($invoice->organization_id, $invoice->id, $invoice->customer_id);
                if ($einvoice['links'] !== []) {
                    StoreEInvoiceFiles::dispatch($invoice->id, $submissionId, $einvoice['links'])->onQueue('billing')->afterCommit();
                }
            } else {
                EInvoiceRejected::dispatch($invoice->organization_id, $invoice->id, $invoice->customer_id);
                $this->notifyFinance($invoice, 'einvoice_rejected', "Comprobante rechazado: {$invoice->fullNumber()}", (string) $result['message']);
            }
        });
    }

    private function markLate(Invoice $invoice): void
    {
        if (($invoice->custom['einvoice']['code'] ?? null) === 'HUB-PLAZO') {
            return;
        }
        $message = 'Pasó el plazo de envío. No se envió a SUNAT; consulte con su contador.';
        $einvoice = array_merge(['provider' => 'einvoice', 'reference' => null, 'cdr' => null, 'simulated' => false], (array) ($invoice->custom['einvoice'] ?? []), ['code' => 'HUB-PLAZO', 'message' => $message]);
        $before = $invoice->attributesToArray();
        $invoice->forceFill(['custom' => array_merge($invoice->custom ?? [], ['einvoice' => $einvoice])])->save();
        $this->audit->record('invoice.einvoice_late', 'invoice', $invoice->id, $before, $invoice->refresh()->attributesToArray(), [], $invoice->customer_id, ['type' => 'system', 'id' => null]);
        $this->notifyFinance($invoice, 'einvoice_late', "Comprobante fuera de plazo: {$invoice->fullNumber()}", $message);
    }
}
