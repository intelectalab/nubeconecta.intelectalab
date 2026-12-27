<?php

declare(strict_types=1);

namespace App\Modules\Automation\Jobs;

use App\Modules\Automation\Actions\TransitionExport;
use App\Modules\Automation\Models\Export;
use App\Modules\Files\Models\File;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\Platform;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Vence las exportaciones terminadas cuyo enlace ya caducó (`expires_at`): las pasa a `expired`,
 * borra el archivo del almacenamiento (es regenerable, no es evidencia) y suelta su fila en `files`.
 * Corre en la organización dueña de cada fila. Idempotente: solo toca exportaciones en `completed`.
 */
final class PurgeExpiredExports implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(CurrentOrganization $organization, TransitionExport $transition): void
    {
        $rows = Platform::crossOrg(fn () => Export::query()->withoutGlobalScope('organization')
            ->where('status', 'completed')->whereNotNull('expires_at')->where('expires_at', '<=', now())
            ->orderBy('expires_at')->limit(2000)->get(['id', 'organization_id']));

        foreach ($rows as $row) {
            $organization->runAs((string) $row->organization_id, function () use ($row, $transition): void {
                DB::transaction(function () use ($row, $transition): void {
                    $export = Export::query()->lockForUpdate()->find($row->id);
                    if ($export === null || $export->status !== 'completed'
                        || $export->expires_at === null || $export->expires_at->isFuture()) {
                        return;
                    }
                    $fileId = $export->file_id;
                    // Anula la FK antes de borrar el archivo (exports.file_id es RESTRICT).
                    $transition($export, 'expired', ['file_id' => null]);
                    if ($fileId !== null && ($file = File::query()->find($fileId)) !== null) {
                        Storage::disk((string) $file->disk)->delete((string) $file->path);
                        $file->delete();
                    }
                });
            });
        }
    }
}
