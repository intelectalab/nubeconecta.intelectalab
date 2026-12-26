<?php

declare(strict_types=1);

namespace App\Modules\Automation\Actions;

use App\Modules\Automation\Models\Export;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Único punto que cambia `exports.status`, con auditoría. */
final class TransitionExport
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $attributes columnas que acompañan a la transición */
    public function __invoke(Export $export, string $to, array $attributes = []): void
    {
        $from = (string) $export->status;
        if (! in_array($to, Export::TRANSITIONS[$from] ?? [], true)) {
            throw new LogicException("Transición de exportación no permitida: {$from} → {$to}.");
        }

        DB::transaction(function () use ($export, $from, $to, $attributes): void {
            $export->forceFill(['status' => $to] + $attributes)->save();
            $this->audit->record(
                "export.{$to}", 'export', $export->id, ['status' => $from],
                ['status' => $to, 'file_id' => $export->file_id, 'error' => $export->error],
                ['report' => $export->report], null, ['type' => 'system', 'id' => null], $export->organization_id,
            );
        });
    }
}
