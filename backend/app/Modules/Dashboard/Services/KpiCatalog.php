<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Siembra idempotente de kpi_definitions desde database/seeds/kpis.json (docs/14).
 * No toca is_active ni sort_order de las filas existentes (los administra el panel).
 */
final class KpiCatalog
{
    /** @return list<array<string, mixed>> */
    public static function load(): array
    {
        $path = rtrim((string) config('hub.seeds_path'), '/\\').'/kpis.json';
        if (! is_file($path)) {
            throw new RuntimeException("No se encontró {$path} (HUB_SEEDS_PATH).");
        }
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        return $data['kpis'];
    }

    /** Crea o actualiza las definiciones de la organización. Devuelve cuántas filas se tocaron. */
    public function sync(string $organizationId): int
    {
        $touched = 0;
        foreach (self::load() as $i => $k) {
            $touched += DB::affectingStatement(
                'INSERT INTO kpi_definitions
                    (organization_id, code, kpi_group, name, definition, formula, source_columns, unit, direction, frequency,
                     dimensions, target_setting_key, detail_screen, sort_order)
                 VALUES (?, ?, ?, ?::jsonb, ?::jsonb, ?, ?::text[], ?, ?, ?, ?::text[], ?, ?, ?)
                 ON CONFLICT (organization_id, code) DO UPDATE SET
                    kpi_group = EXCLUDED.kpi_group, name = EXCLUDED.name, definition = EXCLUDED.definition,
                    formula = EXCLUDED.formula, source_columns = EXCLUDED.source_columns, unit = EXCLUDED.unit,
                    direction = EXCLUDED.direction, frequency = EXCLUDED.frequency, dimensions = EXCLUDED.dimensions,
                    target_setting_key = EXCLUDED.target_setting_key, detail_screen = EXCLUDED.detail_screen,
                    updated_at = now()
                 WHERE (kpi_definitions.formula, kpi_definitions.unit, kpi_definitions.frequency, kpi_definitions.name,
                        kpi_definitions.definition, kpi_definitions.dimensions, kpi_definitions.target_setting_key)
                    IS DISTINCT FROM (EXCLUDED.formula, EXCLUDED.unit, EXCLUDED.frequency, EXCLUDED.name,
                        EXCLUDED.definition, EXCLUDED.dimensions, EXCLUDED.target_setting_key)',
                [
                    $organizationId, $k['code'], $k['group'],
                    json_encode(['es' => $k['name'], 'en' => $k['name_en'] ?? $k['name']], JSON_UNESCAPED_UNICODE),
                    json_encode(['es' => $k['definition']], JSON_UNESCAPED_UNICODE),
                    $k['formula'], self::pgArray($k['sources'] ?? []), $k['unit'], $k['direction'], $k['frequency'],
                    self::pgArray($k['dimensions'] ?? []), $k['target_setting_key'] ?? null, $k['detail_screen'], $i + 1,
                ],
            );
        }

        return $touched;
    }

    /** @param list<string> $items */
    private static function pgArray(array $items): string
    {
        return '{'.implode(',', array_map(static fn (string $s): string => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $s).'"', $items)).'}';
    }
}
