<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Login y correo del cliente por organización (D-53): se retira el índice único
 * GLOBAL de correo `users_global_email_uq` (resto de la "Multitenancy Fase 1 /
 * Opción A", que CLAUDE.md manda no reintroducir). Queda solo el índice único
 * POR ORGANIZACIÓN `users_org_email_uq`, de modo que el mismo correo puede tener
 * una cuenta de portal en varios inquilinos. El login resuelve la organización
 * por el host (ResolveTenantFromHost), así que el correo deja de ser identidad
 * global.
 *
 * Reproduce database/schema.sql. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_global_email_uq');
    }

    public function down(): void
    {
        // Solo se puede recrear si NO hay correos repetidos entre organizaciones.
        // Si los hay (el caso que esta migración habilita), recrearlo fallaría: en
        // ese escenario la bajada no es aplicable y hay que resolver los duplicados
        // antes de volver al modelo de correo global.
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS users_global_email_uq ON users (lower(email)) WHERE deleted_at IS NULL');
    }
};
