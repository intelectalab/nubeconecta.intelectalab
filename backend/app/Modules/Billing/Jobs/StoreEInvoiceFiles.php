<?php

declare(strict_types=1);

namespace App\Modules\Billing\Jobs;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\StoredFile;
use App\Shared\Http\OutboundUrlGuard;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\Platform;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Copia propia del XML, el CDR y el PDF (RN-BIL-021): el respaldo no depende de que el proveedor conserve sus enlaces. */
final class StoreEInvoiceFiles implements ShouldQueue
{
    use Dispatchable, Queueable;

    private const MAX_BYTES = 5_242_880;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 600, 3600, 21600];

    /** @param array<string, string> $links */
    public function __construct(public readonly string $invoiceId, public readonly string $submissionId, public readonly array $links) {}

    public function handle(OutboundUrlGuard $guard, CurrentOrganization $organization): void
    {
        $owner = Platform::crossOrg(fn () => Invoice::withoutGlobalScope('organization')->whereKey($this->invoiceId)->value('organization_id'));
        if ($owner === null) {
            return;
        }
        $organization->set((string) $owner);
        $invoice = Invoice::query()->findOrFail($this->invoiceId);
        $row = DB::table('einvoice_submissions')->where('id', $this->submissionId)->first();
        $failed = false;
        foreach (['xml' => 'application/xml', 'cdr' => 'application/zip', 'pdf' => 'application/pdf'] as $kind => $mime) {
            $url = $this->links[$kind] ?? null;
            if ($row === null || $url === null || $row->{$kind.'_file_id'} !== null) {
                continue;
            }
            $body = $this->download($url, $guard);
            if ($body === null) {
                $failed = true;

                continue;
            }
            // El CDR llega como XML o como ZIP según el proveedor.
            $isZip = str_starts_with($body, 'PK');
            $mime = $kind === 'cdr' && ! $isZip ? 'application/xml' : $mime;
            $extension = $kind === 'pdf' ? 'pdf' : ($isZip ? 'zip' : 'xml');
            $disk = (string) config('hub.billing.proofs.disk', 'local');
            $path = $owner.'/einvoices/'.now()->format('Y/m').'/'.Str::uuid()->toString().'.'.$extension;
            Storage::disk($disk)->put($path, $body);
            $file = new StoredFile;
            $file->forceFill([
                'disk' => $disk, 'path' => $path, 'original_name' => $invoice->fullNumber().'-'.$kind.'.'.$extension, 'mime_type' => $mime,
                'size_bytes' => strlen($body), 'checksum_sha256' => hash('sha256', $body), 'visibility' => 'customer', 'attachable_type' => 'invoice', 'attachable_id' => $invoice->id,
            ])->save();
            DB::table('einvoice_submissions')->where('id', $this->submissionId)->update([$kind.'_file_id' => $file->id, 'updated_at' => now()]);
        }
        if ($failed) {
            throw new RuntimeException('No se pudieron guardar todos los archivos del comprobante.');
        }
    }

    private function download(string $url, OutboundUrlGuard $guard): ?string
    {
        try {
            $options = ['allow_redirects' => false];
            if (($pins = $guard->pins($url, $guard->check($url))) !== []) {
                $options['curl'] = [CURLOPT_RESOLVE => $pins];
            }
            $response = Http::withOptions($options)->timeout(30)->get($url);
            $body = $response->body();
        } catch (\Throwable) {
            return null;
        }

        return $response->successful() && $body !== '' && strlen($body) <= self::MAX_BYTES ? $body : null;
    }
}
