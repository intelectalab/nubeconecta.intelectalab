<?php

declare(strict_types=1);

namespace App\Modules\Support\Http\Controllers;

use App\Modules\Support\Services\InboundMailProcessor;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhook público de correo entrante de Elastic Email (POST /api/v1/webhooks/inbound-mail).
 *
 * Elastic Email NO firma el inbound, así que la única protección es un token
 * secreto imposible de adivinar (`HUB_INBOUND_MAIL_SECRET`), que viaja en la URL
 * (?token=) o en la cabecera X-Inbound-Token; sin él (o con uno distinto) → 401.
 * Responde 200 rápido; el correo se convierte en ticket en InboundMailProcessor.
 */
final class InboundMailController
{
    public function __invoke(Request $request, InboundMailProcessor $processor): JsonResponse
    {
        if (! (bool) config('hub.support.inbound_mail.enabled')) {
            throw new ProblemException(404, 'inbound_mail_disabled', 'El correo entrante no está habilitado.');
        }

        $secret = (string) config('hub.support.inbound_mail.secret', '');
        $provided = (string) ($request->query('token') ?? $request->header('X-Inbound-Token', ''));
        if ($secret === '' || ! hash_equals($secret, $provided)) {
            throw new ProblemException(401, 'invalid_token', 'Token del webhook inválido.');
        }

        $result = $processor->process($request->all());

        return response()->json($result);
    }
}
