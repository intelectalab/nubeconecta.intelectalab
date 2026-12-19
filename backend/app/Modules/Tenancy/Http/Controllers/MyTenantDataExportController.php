<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Files\Models\File;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descarga de la exportación de datos del inquilino cancelado (RN-TEN-010). Es una
 * descarga autenticada (no un enlace público): la cuenta se resuelve por la organización
 * del usuario y solo está disponible mientras la cuenta siga `cancelled` y dentro de los
 * `tenancy.offboarding.export_retention_days` días desde la cancelación.
 */
final class MyTenantDataExportController
{
    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly SettingsReader $settings,
        private readonly AuditLogger $audit,
    ) {}

    /** GET /admin/tenancy/my-subscription/data-export */
    public function download(): StreamedResponse
    {
        $account = TenantAccount::query()->withoutGlobalScope('organization')
            ->where('tenant_organization_id', $this->organization->id())
            ->firstOr(fn () => throw ProblemException::notFound());

        if ($account->status !== 'cancelled' || $account->data_export_file_id === null) {
            throw new ProblemException(404, 'export_unavailable', 'No hay una exportación de datos disponible.');
        }

        $days = max(0, $this->settings->int('tenancy.offboarding.export_retention_days', 30));
        if ($account->cancelled_at === null || $account->cancelled_at->copy()->addDays($days)->isPast()) {
            throw new ProblemException(410, 'export_expired', 'La exportación de datos ya venció.');
        }

        $file = File::query()->withoutGlobalScope('organization')
            ->where('organization_id', $account->organization_id)->find($account->data_export_file_id);
        if ($file === null) {
            throw new ProblemException(404, 'export_unavailable', 'No hay una exportación de datos disponible.');
        }

        $this->audit->record('tenant.data_export_downloaded', 'tenant_account', $account->id, null, null, [], null, null, $account->organization_id);

        return Storage::disk((string) $file->disk)->download((string) $file->path, (string) $file->original_name, ['Content-Type' => 'application/zip']);
    }
}
