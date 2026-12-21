<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Models\User;
use App\Modules\Identity\Http\Middleware\EnforceApiTokenAbilities;
use App\Modules\Identity\Http\Resources\ApiTokenResource;
use App\Modules\Identity\Models\PersonalAccessToken;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Tokens de la API pública del inquilino (M-IDN §10, feature api_access): el personal
 * emite tokens bearer con alcances acotados para que sus programas llamen a la API
 * como su organización. El valor en claro se muestra una sola vez; el token se guarda
 * hasheado y puede revocarse. El alcance real lo hace cumplir EnforceApiTokenAbilities.
 */
final class ApiTokenController
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CurrentOrganization $organization,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        $tokens = PersonalAccessToken::query()
            ->where('organization_id', $this->organization->id())
            ->where('tokenable_type', (new User)->getMorphClass())
            ->orderByDesc('created_at')
            ->get();

        return ApiTokenResource::collection($tokens);
    }

    public function show(string $id): ApiTokenResource
    {
        return new ApiTokenResource($this->find($id));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => [Rule::in(EnforceApiTokenAbilities::ABILITIES)],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:now'],
            'customer_id' => [
                'sometimes', 'nullable', 'uuid',
                Rule::exists('customers', 'id')->where(fn ($q) => $q->where('organization_id', $this->organization->id())->whereNull('deleted_at')),
            ],
        ]);

        /** @var User $user */
        $user = $request->user();
        $abilities = array_values(array_unique($data['abilities']));
        $expiresAt = isset($data['expires_at']) && $data['expires_at'] !== null ? Carbon::parse($data['expires_at']) : null;

        $new = $user->createToken($data['name'], $abilities, $expiresAt);
        /** @var PersonalAccessToken $token */
        $token = $new->accessToken;
        if (! empty($data['customer_id'])) {
            $token->forceFill(['customer_id' => $data['customer_id']])->save();
        }

        // personal_access_tokens usa clave bigint; audit_events.entity_id es uuid, así
        // que el id del token va en metadata (no en entity_id).
        $this->audit->record('api_token.created', 'api_token', null, null, [
            'name' => $token->name, 'abilities' => $abilities, 'customer_id' => $token->customer_id,
        ], ['token_id' => (int) $token->id]);

        $token->setAttribute('plain_text_token', $new->plainTextToken);

        return (new ApiTokenResource($token))->response()->setStatusCode(201);
    }

    public function destroy(string $id): JsonResponse
    {
        $token = $this->find($id);
        $before = ['name' => $token->name, 'abilities' => $token->abilities];
        $token->delete();
        $this->audit->record('api_token.deleted', 'api_token', null, $before, ['deleted' => true], ['token_id' => (int) $id]);

        return response()->json(null, 204);
    }

    private function find(string $id): PersonalAccessToken
    {
        $token = PersonalAccessToken::query()
            ->where('organization_id', $this->organization->id())
            ->where('tokenable_type', (new User)->getMorphClass())
            ->whereKey($id)
            ->first();

        return $token ?? throw ProblemException::notFound();
    }
}
