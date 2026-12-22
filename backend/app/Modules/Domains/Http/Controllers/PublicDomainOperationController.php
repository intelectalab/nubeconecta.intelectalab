<?php

declare(strict_types=1);

namespace App\Modules\Domains\Http\Controllers;

use App\Modules\Domains\Services\DomainOperationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Confirmación pública (sin sesión) de una operación de dominio por token de un solo
 * uso (RN-DOM-002). El token viaja en el cuerpo; la organización se toma de la operación.
 */
final class PublicDomainOperationController
{
    public function __construct(private readonly DomainOperationService $ops) {}

    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'decision' => ['required', 'string', 'in:confirm,deny'],
        ]);

        $op = $this->ops->confirm($data['token'], $data['decision']);

        $message = match ($op->status) {
            'email_confirmed', 'in_review', 'sent', 'completed' => 'Gracias, confirmamos tu operación. Nuestro equipo la tramitará.',
            'cancelled' => 'La operación quedó anulada.',
            default => 'Operación registrada.',
        };

        return response()->json(['data' => ['ok' => true, 'message' => $message]]);
    }
}
