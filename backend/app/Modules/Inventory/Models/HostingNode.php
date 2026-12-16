<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HostingNode extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    /** Umbrales de saturación por defecto si no hay override ni ajuste global. */
    public const DEFAULT_THRESHOLDS = [70, 85, 95];

    protected $table = 'hosting_nodes';
    protected $fillable = ['resource_id', 'kind', 'server_id', 'panel', 'hostname', 'ip', 'disk_quota_mb', 'disk_used_mb', 'accounts_limit', 'accounts_used', 'accepts_new_accounts', 'capacity_thresholds', 'cpanel_license_tier'];
    protected $attributes = ['panel' => 'whm', 'status' => 'active', 'accepts_new_accounts' => true, 'version' => 1];
    protected function casts(): array { return ['disk_quota_mb' => 'integer', 'disk_used_mb' => 'integer', 'accounts_limit' => 'integer', 'accounts_used' => 'integer', 'accepts_new_accounts' => 'boolean', 'capacity_thresholds' => 'array', 'last_synced_at' => 'datetime', 'version' => 'integer']; }
    public function resource(): BelongsTo { return $this->belongsTo(Resource::class); }
    public function server(): BelongsTo { return $this->belongsTo(Server::class); }
    public function hostingAccounts(): HasMany { return $this->hasMany(HostingAccount::class); }

    /**
     * Umbrales efectivos (override del nodo o la lista global), saneados y ordenados.
     *
     * @param  list<int|string>  $global  ajuste inventory.capacity_thresholds
     * @return list<int>
     */
    public function effectiveThresholds(array $global): array
    {
        $raw = is_array($this->capacity_thresholds) && $this->capacity_thresholds !== [] ? $this->capacity_thresholds : $global;
        $clean = array_values(array_filter(array_map('intval', $raw), static fn (int $n): bool => $n > 0 && $n <= 100));
        sort($clean);

        return $clean !== [] ? $clean : self::DEFAULT_THRESHOLDS;
    }

    /**
     * Instantánea de capacidad del nodo. Reutilizada por el Resource y por el job de umbrales.
     * usage_percent es el mayor de disco y cuentas (el cuello de botella).
     *
     * @param  list<int|string>  $global
     * @return array{disk_percent: float|null, accounts_percent: float|null, usage_percent: float|null, disk_available_mb: int|null, accounts_available: int|null, thresholds: list<int>, threshold_level: int|null, over_critical: bool}
     */
    public function capacitySnapshot(array $global): array
    {
        $thresholds = $this->effectiveThresholds($global);
        $disk = self::ratio($this->disk_used_mb, $this->disk_quota_mb);
        $accounts = self::ratio($this->accounts_used, $this->accounts_limit);
        $usage = self::maxNullable($disk, $accounts);

        $level = null;
        if ($usage !== null) {
            foreach ($thresholds as $t) {
                if ($usage >= $t) {
                    $level = $t;
                }
            }
        }
        $critical = end($thresholds) ?: null;

        return [
            'disk_percent' => $disk,
            'accounts_percent' => $accounts,
            'usage_percent' => $usage,
            'disk_available_mb' => $this->disk_quota_mb !== null ? max(0, (int) $this->disk_quota_mb - (int) $this->disk_used_mb) : null,
            'accounts_available' => $this->accounts_limit !== null ? max(0, (int) $this->accounts_limit - (int) $this->accounts_used) : null,
            'thresholds' => $thresholds,
            'threshold_level' => $level,
            'over_critical' => $usage !== null && $critical !== null && $usage >= $critical,
        ];
    }

    /** Porcentaje de uso (0-100, un decimal) o null si no hay capacidad contratada. */
    private static function ratio(?int $used, ?int $quota): ?float
    {
        if ($quota === null || $quota <= 0) {
            return null;
        }

        return round(((int) $used) / $quota * 100, 1);
    }

    private static function maxNullable(?float $a, ?float $b): ?float
    {
        $values = array_filter([$a, $b], static fn (?float $v): bool => $v !== null);

        return $values === [] ? null : max($values);
    }
}
