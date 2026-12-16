<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Services;

use App\Modules\Monitoring\Models\Alert;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Support\Facades\DB;

final class AlertService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Abre (o reutiliza) una alerta por su dedupe_key: si ya hay una abierta/reconocida
     * con esa clave, la devuelve sin duplicar (índice único parcial). Idempotente.
     *
     * @param  array{type: string, severity: string, title: string, dedupe_key: string, source_type?: ?string, source_id?: ?string, customer_id?: ?string, detail?: array<string, mixed>}  $data
     */
    public function raise(array $data): Alert
    {
        return DB::transaction(function () use ($data): Alert {
            $existing = Alert::query()->where('dedupe_key', $data['dedupe_key'])->where('status', '!=', 'resolved')->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing;
            }

            $alert = new Alert;
            $alert->forceFill([
                'type' => $data['type'], 'severity' => $data['severity'], 'title' => $data['title'], 'dedupe_key' => $data['dedupe_key'],
                'source_type' => $data['source_type'] ?? null, 'source_id' => $data['source_id'] ?? null, 'customer_id' => $data['customer_id'] ?? null,
                'detail' => $data['detail'] ?? [], 'status' => 'open',
            ])->save();
            $this->audit->record('alert.raised', 'alert', $alert->id, null, $alert->refresh()->attributesToArray(), [], $alert->customer_id);

            return $alert;
        });
    }

    public function acknowledge(Alert $alert, ?int $version = null): Alert
    {
        return DB::transaction(function () use ($alert, $version): Alert {
            $alert = Alert::query()->lockForUpdate()->findOrFail($alert->id);
            if ($version !== null) {
                VersionGuard::check($alert, $version);
            }
            if ($alert->status !== 'open') {
                throw ProblemException::validation(['status' => ['Solo se puede reconocer una alerta abierta.']]);
            }
            $before = $alert->attributesToArray();
            $alert->forceFill(['status' => 'acknowledged', 'acknowledged_by' => auth()->id(), 'acknowledged_at' => now()])->save();
            $this->audit->record('alert.acknowledged', 'alert', $alert->id, $before, $alert->refresh()->attributesToArray(), [], $alert->customer_id);

            return $alert;
        });
    }

    public function resolve(Alert $alert, ?int $version, string $reason): Alert
    {
        return DB::transaction(function () use ($alert, $version, $reason): Alert {
            $alert = Alert::query()->lockForUpdate()->findOrFail($alert->id);
            if ($version !== null) {
                VersionGuard::check($alert, $version);
            }
            if ($alert->status === 'resolved') {
                throw ProblemException::validation(['status' => ['La alerta ya está resuelta.']]);
            }
            $before = $alert->attributesToArray();
            $alert->forceFill(['status' => 'resolved', 'resolved_at' => now(), 'detail' => ['resolution' => $reason] + ($alert->detail ?? [])])->save();
            $this->audit->record('alert.resolved', 'alert', $alert->id, $before, $alert->refresh()->attributesToArray(), [], $alert->customer_id);

            return $alert;
        });
    }

    /**
     * Sube la severidad de una alerta abierta si la nueva es mayor (nunca la baja).
     * Devuelve la alerta (modificada o no). Para escalado de umbrales de capacidad.
     *
     * @param  array<string, mixed>  $detail
     */
    public function escalate(Alert $alert, string $severity, array $detail = []): Alert
    {
        $rank = ['low' => 0, 'medium' => 1, 'high' => 2, 'critical' => 3];
        if (($rank[$severity] ?? 0) <= ($rank[$alert->severity] ?? 0)) {
            return $alert;
        }

        return DB::transaction(function () use ($alert, $severity, $detail): Alert {
            $alert = Alert::query()->lockForUpdate()->findOrFail($alert->id);
            $before = $alert->attributesToArray();
            $alert->forceFill(['severity' => $severity, 'detail' => $detail + ($alert->detail ?? [])])->save();
            $this->audit->record('alert.escalated', 'alert', $alert->id, $before, $alert->refresh()->attributesToArray(), [], $alert->customer_id);

            return $alert;
        });
    }

    /**
     * Resuelve automáticamente la alerta abierta con esa dedupe_key, si existe (recuperación).
     */
    public function autoResolve(string $dedupeKey): void
    {
        $alert = Alert::query()->where('dedupe_key', $dedupeKey)->where('status', '!=', 'resolved')->first();
        if ($alert !== null) {
            $this->resolve($alert, (int) $alert->version, 'Recuperado automáticamente: el uso volvió por debajo del umbral.');
        }
    }
}
