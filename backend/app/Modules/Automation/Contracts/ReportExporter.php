<?php

declare(strict_types=1);

namespace App\Modules\Automation\Contracts;

/**
 * Generador de un reporte del motor de exportaciones (tabla `exports`). Cada módulo dueño
 * implementa el suyo y lo registra con la etiqueta `ReportExporter::TAG`. Se ejecuta con la
 * organización dueña de la exportación ya fijada. Nunca entrega secretos ni notas internas.
 */
interface ReportExporter
{
    public const TAG = 'automation.report_exporters';

    /** Valor de `exports.report`. */
    public function report(): string;

    /** Permiso `<modulo>.<entidad>.export` del módulo dueño. */
    public function permission(): string;

    /**
     * Valida los filtros del listado de origen (422 si alguno no existe o está mal formado).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function validateFilters(array $filters): array;

    /** @return list<string> encabezados en español */
    public function headers(): array;

    /**
     * @param  array<string, mixed>  $filters
     * @return iterable<list<string>>
     */
    public function rows(array $filters): iterable;
}
