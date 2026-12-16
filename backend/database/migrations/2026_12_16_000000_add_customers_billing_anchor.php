<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fecha única de facturación anual por cliente (RN-BIL-066, historia 520).
 *
 * Añade el modo unified_date a customers.invoice_consolidation y el ancla de la
 * fecha única: billing_anchor_month (1-12) y billing_anchor_day (1-28), nulables.
 * El modo unified_date exige ambas (la base rechaza con 23514 si faltan); fuera de
 * ese modo el ancla puede quedar no nula (volver a consolidated no mueve fechas).
 * El esquema canónico database/schema.sql lo refleja. Idempotente. Solo PostgreSQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared(<<<'SQL'
            ALTER TABLE customers ADD COLUMN IF NOT EXISTS billing_anchor_month smallint NULL;
            ALTER TABLE customers ADD COLUMN IF NOT EXISTS billing_anchor_day   smallint NULL;

            ALTER TABLE customers DROP CONSTRAINT IF EXISTS customers_invoice_consolidation_check;
            ALTER TABLE customers ADD CONSTRAINT customers_invoice_consolidation_check
                CHECK (invoice_consolidation IN ('consolidated','per_service','unified_date'));

            ALTER TABLE customers DROP CONSTRAINT IF EXISTS customers_billing_anchor_month_check;
            ALTER TABLE customers ADD CONSTRAINT customers_billing_anchor_month_check
                CHECK (billing_anchor_month IS NULL OR billing_anchor_month BETWEEN 1 AND 12);

            ALTER TABLE customers DROP CONSTRAINT IF EXISTS customers_billing_anchor_day_check;
            ALTER TABLE customers ADD CONSTRAINT customers_billing_anchor_day_check
                CHECK (billing_anchor_day IS NULL OR billing_anchor_day BETWEEN 1 AND 28);

            ALTER TABLE customers DROP CONSTRAINT IF EXISTS customers_unified_date_anchor_check;
            ALTER TABLE customers ADD CONSTRAINT customers_unified_date_anchor_check
                CHECK (invoice_consolidation <> 'unified_date'
                       OR (billing_anchor_month IS NOT NULL AND billing_anchor_day IS NOT NULL));
        SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared(<<<'SQL'
            ALTER TABLE customers DROP CONSTRAINT IF EXISTS customers_unified_date_anchor_check;
            ALTER TABLE customers DROP CONSTRAINT IF EXISTS customers_billing_anchor_day_check;
            ALTER TABLE customers DROP CONSTRAINT IF EXISTS customers_billing_anchor_month_check;
            ALTER TABLE customers DROP CONSTRAINT IF EXISTS customers_invoice_consolidation_check;
            ALTER TABLE customers ADD CONSTRAINT customers_invoice_consolidation_check
                CHECK (invoice_consolidation IN ('consolidated','per_service'));
            ALTER TABLE customers DROP COLUMN IF EXISTS billing_anchor_day;
            ALTER TABLE customers DROP COLUMN IF EXISTS billing_anchor_month;
        SQL);
    }
};
