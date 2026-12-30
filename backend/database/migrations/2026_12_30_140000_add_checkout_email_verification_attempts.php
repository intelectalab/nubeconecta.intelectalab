<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Antifuerza bruta del código de verificación de correo de la compra de invitado (M-ORD):
 * cuenta los intentos fallidos por sesión y, al llegar al tope, invalida el código. Añade
 * `checkout_sessions.email_verification_attempts` en paridad con database/schema.sql.
 *
 * Idempotente: en una base nueva ya la trae el esquema canónico (no-op); en una base previa
 * (prod, donde create_cart_tables ya corrió) la añade aquí.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }
        $db->unprepared('ALTER TABLE checkout_sessions ADD COLUMN IF NOT EXISTS email_verification_attempts smallint NOT NULL DEFAULT 0;');
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }
        $db->unprepared('ALTER TABLE checkout_sessions DROP COLUMN IF EXISTS email_verification_attempts;');
    }
};
