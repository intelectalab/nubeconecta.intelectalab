<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\Portal;

use App\Modules\Identity\Http\Resources\PortalSessionResource;
use App\Modules\Identity\Models\UserSession;
use App\Modules\Identity\Services\AuthSessionManager;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /api/v1/portal/sessions: sesiones propias del cliente y cierre remoto. */
final class PortalSessionController
{
    public function __construct(private readonly AuthSessionManager $sessions, private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $currentId = $this->sessions->current($request)?->id;
        $rows = UserSession::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->orderByDesc('last_activity_at')
            ->get();

        return response()->json(['data' => $rows->map(
            fn (UserSession $s) => (new PortalSessionResource($s, $s->id === $currentId))->resolve($request),
        )->all()])->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $session = UserSession::query()->where('user_id', $request->user()->id)->findOrFail($id);
        if ($session->id === $this->sessions->current($request)?->id) {
            throw new ProblemException(400, 'cannot_revoke_current', 'No puedes cerrar la sesión que estás usando desde esta lista.');
        }
        if ($session->revoked_at === null) {
            $session->forceFill(['revoked_at' => now()])->save();
            $this->audit->record('identity.session.revoked', 'user_session', $session->id, metadata: ['by' => 'self']);
        }

        return response()->json(null, 204)->header('Cache-Control', 'no-store');
    }
}
