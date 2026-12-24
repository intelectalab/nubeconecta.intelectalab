<?php

declare(strict_types=1);

namespace App\Modules\Billing\Jobs;

use App\Modules\Billing\Contracts\EInvoiceConnector;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\EInvoiceConnectorResolver;
use App\Modules\Billing\Services\EInvoiceService;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\Platform;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Vigila los comprobantes y las bajas sin respuesta: consulta los que el proveedor ya
 * tiene, reintenta los que no llegaron y avisa a Finanzas cuando el plazo está por vencer.
 * Sin proveedor conectado solo avisa: no genera intentos inútiles.
 */
final class CheckPendingEInvoices implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    private const BATCH = 200;

    public int $uniqueFor = 900;

    public function handle(EInvoiceService $einvoices, EInvoiceConnectorResolver $resolver, EInvoiceConnector $connector, CurrentOrganization $organization): void
    {
        $rows = Platform::crossOrg(fn () => DB::table('invoices')->where('status', '<>', 'draft')
            ->where(fn ($q) => $q->where('fiscal_status', 'pending')->orWhereRaw("custom->'einvoice'->'void_pending' is not null"))
            ->orderByRaw("coalesce((custom->'einvoice'->>'checked_at')::timestamptz, created_at)")->limit(self::BATCH)->get(['id', 'organization_id']));

        foreach ($rows as $row) {
            try {
                $organization->set((string) $row->organization_id);
                $invoice = Invoice::query()->find($row->id);
                if ($invoice !== null) {
                    $this->check($invoice, $einvoices, $resolver, $connector);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function check(Invoice $invoice, EInvoiceService $einvoices, EInvoiceConnectorResolver $resolver, EInvoiceConnector $connector): void
    {
        $voiding = isset($invoice->custom['einvoice']['void_pending']);
        $deadline = $einvoices->deadline($invoice);
        if (! $voiding && $deadline !== null && now()->toDateString() >= $deadline->subDay()->toDateString()
            && ! $einvoices->isLate($invoice) && Cache::add('einvoice-deadline:'.$invoice->id.':'.now()->toDateString(), 1, 86400)) {
            $einvoices->notifyFinance($invoice, 'einvoice_deadline', "Por vencer el plazo de {$invoice->fullNumber()}", 'El último día para enviarlo a SUNAT es el '.$deadline->format('d/m/Y').'.');
        }

        $last = DB::table('einvoice_submissions')->where('invoice_id', $invoice->id)->orderByDesc('created_at')->orderByDesc('id')->first(['status', 'sent_at']);
        if ($voiding || $last?->status === 'sent') {
            $einvoices->refresh($invoice->id, $connector);
        } elseif ($resolver->configured() && ! $einvoices->isLate($invoice) && ($last === null || $last->sent_at === null || now()->subHours(2)->gt($last->sent_at))) {
            SubmitEInvoice::dispatch($invoice->id)->onQueue('billing');
        } elseif ($einvoices->isLate($invoice)) {
            $einvoices->submit($invoice->id, $connector); // solo lo marca fuera de plazo y avisa una vez
        }
        // Rota la cola: el siguiente lote empieza por los que llevan más tiempo sin revisar.
        DB::table('invoices')->where('id', $invoice->id)->update(['custom' => DB::raw("jsonb_set(custom, '{einvoice}', coalesce(custom->'einvoice', '{}'::jsonb) || jsonb_build_object('checked_at', now()::text))")]);
    }
}
