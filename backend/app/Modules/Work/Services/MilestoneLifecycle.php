<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Billing\Contracts\MilestoneInvoicer;
use App\Modules\Work\Events\WorkMilestoneAccepted;
use App\Modules\Work\Events\WorkMilestoneActivated;
use App\Modules\Work\Events\WorkMilestoneDelivered;
use App\Modules\Work\Events\WorkMilestoneSkipped;
use App\Modules\Work\Events\WorkProjectCompleted;
use App\Modules\Work\Models\WorkMilestone;
use App\Modules\Work\Models\WorkProject;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Ciclo del hito de un proyecto a medida (docs/03 §work_milestones, RN-WRK-001 a RN-WRK-004):
 * pending → active → delivered → accepted, y pending|active → skipped. Cada transición bloquea la fila, valida,
 * audita y emite su evento. Al aceptar con acta se factura el hito con Billing por el contrato `MilestoneInvoicer`
 * (Work no factura ni numera por su cuenta, RN-WRK-003) y el comprobante queda en `invoice_id`
 * (índice único `work_milestones_invoice_uq`).
 */
final class MilestoneLifecycle
{
    public function __construct(private readonly AuditLogger $audit, private readonly MilestoneInvoicer $invoicer) {}

    public function activate(string $id, ?string $reason, ?int $version): WorkMilestone
    {
        return DB::transaction(function () use ($id, $reason, $version): WorkMilestone {
            $m = $this->lock($id, $version);
            $reason = $this->clean($reason);
            $this->expect($m, ['pending'], 'activate');
            if ($m->activation !== 'always' && $reason === null) {
                throw ProblemException::validation(['reason' => ['Una fase condicionada u opcional se activa con un motivo escrito (RN-WRK-001).']]);
            }
            $before = $m->attributesToArray();
            $m->forceFill(['status' => 'active', 'activated_at' => now(), 'activation_reason' => $reason])->save();
            $this->audit->record('work_milestone.activated', 'work_milestone', $m->id, $before, $m->refresh()->attributesToArray(), ['reason' => $reason], $this->customerId($m));
            WorkMilestoneActivated::dispatch((string) $m->organization_id, $m->work_project_id, $m->id);

            return $m;
        });
    }

    public function deliver(string $id, ?int $version): WorkMilestone
    {
        return DB::transaction(function () use ($id, $version): WorkMilestone {
            $m = $this->lock($id, $version);
            $this->expect($m, ['active'], 'deliver');
            $before = $m->attributesToArray();
            $m->forceFill(['status' => 'delivered', 'delivered_at' => now()])->save();
            $this->audit->record('work_milestone.delivered', 'work_milestone', $m->id, $before, $m->refresh()->attributesToArray(), [], $this->customerId($m));
            WorkMilestoneDelivered::dispatch((string) $m->organization_id, $m->work_project_id, $m->id);

            return $m;
        });
    }

    /**
     * `delivered → accepted` con el acta firmada y su factura. Repetir la aceptación de un hito ya aceptado devuelve
     * el hito tal cual, sin emitir otro comprobante (RN-WRK-003).
     */
    public function accept(string $id, ?string $fileId, ?string $acceptedAt, ?int $version): WorkMilestone
    {
        return DB::transaction(function () use ($id, $fileId, $acceptedAt, $version): WorkMilestone {
            $m = $this->lock($id, null);
            if ($m->status === 'accepted') {
                return $m;
            }
            if ($version !== null) {
                VersionGuard::check($m, $version);
            }
            $this->expect($m, ['delivered'], 'accept');
            if ($fileId === null || ! DB::table('files')->where('id', $fileId)->where('organization_id', $m->organization_id)->whereNull('deleted_at')->exists()) {
                throw ProblemException::validation(['acceptance_file_id' => ['El acta de aceptación firmada es obligatoria y debe existir (RN-WRK-002).']]);
            }
            $project = WorkProject::query()->lockForUpdate()->findOrFail($m->work_project_id);
            $accepted = $acceptedAt === null ? CarbonImmutable::now() : CarbonImmutable::parse($acceptedAt);
            $before = $m->attributesToArray();
            $invoiceId = null;
            if ($m->amount_minor > 0) {
                if ($project->customer_id === null || $m->currency === null) {
                    throw ProblemException::validation(['customer_id' => ['El proyecto no tiene cliente o el hito no tiene moneda: no se puede facturar.']]);
                }
                $number = WorkMilestone::query()->where('work_project_id', $project->id)->where('sort_order', '<=', $m->sort_order)->count();
                $result = $this->invoicer->invoiceOneTimeCharge([
                    'customer_id' => $project->customer_id, 'currency' => trim($m->currency), 'amount_minor' => (int) $m->amount_minor,
                    'description' => "Fase {$number}: {$m->name}", 'reference_id' => $m->id,
                ]);
                $invoiceId = $result['invoice_id'];
            }
            $days = $project->support_days_per_phase;
            $m->forceFill([
                'status' => 'accepted', 'accepted_at' => $accepted, 'acceptance_file_id' => $fileId, 'invoice_id' => $invoiceId,
                'support_until' => $days === null ? null : $accepted->addDays($days)->toDateString(),
            ])->save();
            $this->audit->record('work_milestone.accepted', 'work_milestone', $m->id, $before, $m->refresh()->attributesToArray(), ['invoice_id' => $invoiceId], $project->customer_id);
            WorkMilestoneAccepted::dispatch((string) $m->organization_id, $m->work_project_id, $m->id);
            $this->completeProjectIfDone($project);

            return $m;
        });
    }

    public function skip(string $id, ?string $reason, ?int $version): WorkMilestone
    {
        return DB::transaction(function () use ($id, $reason, $version): WorkMilestone {
            $m = $this->lock($id, $version);
            $reason = $this->clean($reason);
            $this->expect($m, ['pending', 'active'], 'skip');
            if ($reason === null) {
                throw ProblemException::validation(['reason' => ['Una fase que no se ejecutará se descarta con un motivo escrito (RN-WRK-001).']]);
            }
            $before = $m->attributesToArray();
            $m->forceFill(['status' => 'skipped', 'skipped_reason' => $reason])->save();
            $this->audit->record('work_milestone.skipped', 'work_milestone', $m->id, $before, $m->refresh()->attributesToArray(), ['reason' => $reason], $this->customerId($m));
            WorkMilestoneSkipped::dispatch((string) $m->organization_id, $m->work_project_id, $m->id);
            $this->completeProjectIfDone(WorkProject::query()->lockForUpdate()->findOrFail($m->work_project_id));

            return $m;
        });
    }

    /** `active → completed` del proyecto cuando todos sus hitos están aceptados o descartados (RN-WRK-004). */
    private function completeProjectIfDone(WorkProject $project): void
    {
        if ($project->status !== 'active' || WorkMilestone::query()->where('work_project_id', $project->id)->whereNotIn('status', ['accepted', 'skipped'])->exists()) {
            return;
        }
        $before = $project->attributesToArray();
        $months = $project->golive_support_months;
        $project->forceFill(['status' => 'completed', 'golive_support_until' => $months === null ? null : now()->addMonths($months)->toDateString()])->save();
        $this->audit->record('work_project.completed', 'work_project', $project->id, $before, $project->refresh()->attributesToArray(), [], $project->customer_id);
        WorkProjectCompleted::dispatch((string) $project->organization_id, $project->id);
    }

    private function lock(string $id, ?int $version): WorkMilestone
    {
        $m = WorkMilestone::query()->lockForUpdate()->find($id);
        if ($m === null) {
            throw ProblemException::notFound();
        }
        if ($version !== null) {
            VersionGuard::check($m, $version);
        }

        return $m;
    }

    /** @param list<string> $from */
    private function expect(WorkMilestone $m, array $from, string $action): void
    {
        if (! in_array($m->status, $from, true)) {
            throw new ProblemException(409, 'invalid_transition', "El hito no admite «{$action}» en estado {$m->status}.", ['status' => $m->status]);
        }
    }

    private function clean(?string $text): ?string
    {
        $text = $text === null ? null : trim($text);

        return $text === '' ? null : $text;
    }

    private function customerId(WorkMilestone $m): ?string
    {
        return WorkProject::query()->whereKey($m->work_project_id)->value('customer_id');
    }
}
