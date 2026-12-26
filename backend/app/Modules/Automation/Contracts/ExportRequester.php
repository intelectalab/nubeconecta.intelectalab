<?php

declare(strict_types=1);

namespace App\Modules\Automation\Contracts;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Entrada al motor de exportaciones para los módulos (`POST /admin/<recurso>/exports`). */
interface ExportRequester
{
    /**
     * Comprueba el permiso de exportación de la entidad, crea la fila en `exports` y la encola.
     *
     * @param  array<string, mixed>  $filters
     */
    public function request(Request $request, string $report, array $filters, string $format): JsonResource;
}
