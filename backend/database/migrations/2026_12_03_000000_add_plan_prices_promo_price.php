<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `plan_prices.promo_price_minor`: precio promocional del PRIMER periodo
 * (estilo Hostinger: "S/ X el primer año, luego renueva a S/ Y"). Opcional
 * (NULL = sin promo, el plan cobra siempre price_minor). price_minor pasa a
 * ser el precio de renovación/ordinario; no se migra ningún dato.
 *
 * El esquema canónico `database/schema.sql` ya refleja la columna; esta
 * migración la aplica a instalaciones existentes. Idempotente. Solo PostgreSQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }
        $db->unprepared('ALTER TABLE plan_prices ADD COLUMN IF NOT EXISTS promo_price_minor bigint NULL CHECK (promo_price_minor IS NULL OR promo_price_minor >= 0);');
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }
        $db->unprepared('ALTER TABLE plan_prices DROP COLUMN IF EXISTS promo_price_minor;');
    }
};
