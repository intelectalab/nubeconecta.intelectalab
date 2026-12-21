<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs;

use App\Modules\Files\Models\File;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\Platform;
use App\Shared\Settings\SettingsReader;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Exportación completa de los datos del inquilino al cancelarse su cuenta (RN-TEN-010).
 * Genera un .zip con un JSON por tabla de negocio de su organización, lo guarda como
 * archivo privado en la organización OPERADORA y fija `tenant_accounts.data_export_file_id`.
 *
 * Nunca incluye valores de secretos (RN-VLT-004): se omiten por completo las tablas de la
 * bóveda, credenciales y sesiones (`EXCLUDED_TABLES`) y, en el resto, las columnas con
 * secretos, contraseñas, tokens o hashes (`SENSITIVE_COLUMN`). Idempotente: si la cuenta ya
 * tiene exportación, o no está `cancelled`, no hace nada.
 */
final class ExportTenantData implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 3;

    /** Tablas que no se exportan jamás: secretos, credenciales, sesiones y claves de idempotencia. */
    public const EXCLUDED_TABLES = [
        'secrets', 'secret_grants', 'secret_access_logs', 'one_time_links',
        'personal_access_tokens', 'mfa_recovery_codes', 'email_login_codes', 'user_tokens',
        'user_sessions', 'trusted_devices', 'password_histories', 'idempotency_keys', 'wp_site_tokens',
    ];

    /** Columnas con valores sensibles que se quitan de cualquier tabla exportada. */
    public const SENSITIVE_COLUMN = '/(^|_)(token|password|secret|ciphertext|nonce|totp)(_|$)|_hash$/';

    public function __construct(public readonly string $tenantAccountId) {}

    public function handle(AuditLogger $audit, SettingsReader $settings): void
    {
        Platform::crossOrg(function () use ($audit, $settings): void {
            $account = TenantAccount::query()->withoutGlobalScope('organization')->find($this->tenantAccountId);
            if ($account === null || $account->status !== 'cancelled'
                || $account->data_export_file_id !== null || $account->tenant_organization_id === null) {
                return;
            }

            $tmp = tempnam(sys_get_temp_dir(), 'tenant-export-');
            if ($tmp === false) {
                throw new RuntimeException('No se pudo crear el archivo temporal de la exportación.');
            }
            $parts = [];
            try {
                $manifest = $this->buildZip($tmp, $account, $parts);

                $disk = (string) config('hub.files.disk', 'local');
                $path = sprintf('organizations/%s/tenant_exports/%s.zip', $account->organization_id, (string) Str::uuid7());
                $stream = fopen($tmp, 'rb');
                try {
                    if (! Storage::disk($disk)->put($path, $stream, ['visibility' => 'private'])) {
                        throw new RuntimeException('No se pudo guardar la exportación.');
                    }
                } finally {
                    fclose($stream);
                }

                $days = max(0, $settings->int('tenancy.offboarding.export_retention_days', 30));
                DB::transaction(function () use ($account, $disk, $path, $tmp, $days, $manifest, $audit): void {
                    $file = new File;
                    $file->forceFill([
                        'organization_id' => $account->organization_id,   // la operadora, dueña de la cuenta
                        'disk' => $disk,
                        'path' => $path,
                        'original_name' => sprintf('export-%s-%s.zip', $account->subdomain, now()->format('Ymd')),
                        'mime_type' => 'application/zip',
                        'size_bytes' => (int) filesize($tmp),
                        'checksum_sha256' => hash_file('sha256', $tmp),
                        'scan_status' => 'clean',   // lo generó el sistema
                        'visibility' => 'internal',
                        'retention_until' => now()->addDays($days)->toDateString(),
                    ])->save();

                    $account->forceFill(['data_export_file_id' => $file->id])->save();

                    $audit->record(
                        'tenant.data_exported', 'tenant_account', $account->id, null,
                        ['data_export_file_id' => $file->id],
                        ['tables' => count($manifest['tables']), 'rows' => array_sum($manifest['tables'])],
                        null, ['type' => 'system'], $account->organization_id,
                    );
                });
            } finally {
                @unlink($tmp);
                foreach ($parts as $p) {
                    @unlink($p);
                }
            }
        });
    }

    /**
     * @param  list<string>  $parts  archivos temporales que el llamador debe borrar
     * @return array{tables: array<string,int>}
     */
    private function buildZip(string $target, TenantAccount $account, array &$parts): array
    {
        $zip = new ZipArchive;
        if ($zip->open($target, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el .zip de la exportación.');
        }

        $counts = [];
        foreach ($this->exportableTables() as $table) {
            $columns = array_values(array_filter(
                DB::getSchemaBuilder()->getColumnListing($table),
                fn (string $c): bool => ! preg_match(self::SENSITIVE_COLUMN, $c),
            ));
            $part = tempnam(sys_get_temp_dir(), 'tenant-export-part-');
            $parts[] = $part;
            $h = fopen($part, 'wb');
            fwrite($h, '[');
            $n = 0;
            foreach (DB::table($table)->where('organization_id', $account->tenant_organization_id)->select($columns)->cursor() as $row) {
                $json = json_encode($this->clean((array) $row), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
                fwrite($h, ($n++ > 0 ? ',' : '').$json);
            }
            fwrite($h, ']');
            fclose($h);
            if ($n === 0) {
                continue;
            }
            $counts[$table] = $n;
            $zip->addFile($part, $table.'.json');
        }

        $zip->addFromString('manifest.json', json_encode([
            'tenant' => ['id' => $account->tenant_organization_id, 'legal_name' => $account->legal_name, 'subdomain' => $account->subdomain],
            'generated_at' => now()->toIso8601String(),
            'tables' => $counts,
            'excluded' => 'Valores de secretos, contraseñas, tokens y hashes (RN-VLT-004).',
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $zip->close();

        return ['tables' => $counts];
    }

    /** @return list<string> tablas con organization_id, sin las excluidas */
    private function exportableTables(): array
    {
        $tables = DB::table('information_schema.columns')
            ->where('table_schema', 'public')->where('column_name', 'organization_id')
            ->orderBy('table_name')->pluck('table_name')->all();

        return array_values(array_diff($tables, self::EXCLUDED_TABLES));
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function clean(array $row): array
    {
        foreach ($row as $k => $v) {
            if (is_resource($v)) {
                $row[$k] = null;   // binarios (bytea) no se exportan en JSON
            }
        }

        return $row;
    }
}
