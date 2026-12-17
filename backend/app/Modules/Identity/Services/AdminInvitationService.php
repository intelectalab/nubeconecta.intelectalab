<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Mail\PanelInvitationMail;
use Illuminate\Support\Facades\Mail;

/**
 * Invitación al panel para un administrador de personal (staff), p. ej. el primer
 * administrador de un inquilino recién aprovisionado: emite un token de un solo uso
 * (reutiliza UserTokenService::INVITATION) y envía el enlace de activación al panel.
 * El correo no lleva contraseña; el token es la credencial.
 */
final class AdminInvitationService
{
    public function __construct(private readonly UserTokenService $tokens) {}

    public function send(User $user): void
    {
        $token = $this->tokens->issue($user, UserTokenService::INVITATION);
        $hours = max(1, (int) config('hub.auth.invitation_hours', 72));
        $brand = (string) (config('hub.portal.brand') ?: 'NubeConecta');

        Mail::to($user->email)->queue(new PanelInvitationMail(
            recipientName: $user->name,
            url: PanelInvitationMail::link($token),
            expiresIn: $hours.($hours === 1 ? ' hora' : ' horas'),
            brand: $brand,
        ));
    }
}
