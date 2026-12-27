<?php

declare(strict_types=1);

namespace App\Modules\Vault\Http\Controllers;

use App\Modules\Vault\Services\VaultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Consumo PÚBLICO de un enlace de un solo uso (sin sesión): el token ES la
 * credencial. Entrega el valor una vez y lo marca consumido. Sin caché.
 */
final class PublicOneTimeLinkController
{
    public function __construct(private readonly VaultService $vault) {}

    /**
     * Página que abre el cliente. Mirarla NO gasta el enlace (los antivirus y las vistas previas de los
     * chats abren los enlaces solos): el valor se pide con POST cuando la persona pulsa el botón.
     */
    public function page(string $token): Response
    {
        $nonce = base64_encode(random_bytes(16));

        return response()->view('vault::one-time', ['nonce' => $nonce], 200, [
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'nonce-{$nonce}'; script-src 'nonce-{$nonce}'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
        ]);
    }

    public function consume(Request $request, string $token): JsonResponse
    {
        $result = $this->vault->consumeOneTimeLink($token, $request);

        return response()->json(['data' => $result])->header('Cache-Control', 'no-store');
    }
}
