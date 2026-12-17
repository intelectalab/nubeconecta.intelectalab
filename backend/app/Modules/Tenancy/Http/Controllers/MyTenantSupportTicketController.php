<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Models\User;
use App\Modules\Support\Http\Resources\TicketMessageResource;
use App\Modules\Tenancy\Http\Resources\TenantSupportTicketResource;
use App\Modules\Tenancy\Services\TenantSupportTicketService;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * P-TEN-06: el personal del inquilino abre, lista y responde sus tickets de soporte a
 * NubeConecta desde su propio panel. La cuenta se resuelve por la organización del
 * usuario (sin IDOR); un usuario de la organización operadora recibe 404 (RN-TEN-018).
 */
final class MyTenantSupportTicketController
{
    public function __construct(private readonly TenantSupportTicketService $service) {}

    public function index(Request $request): JsonResponse
    {
        $account = $this->service->resolveAccountOrFail();

        return CursorPagination::respond(
            $this->service->query($account),
            $request,
            ['number', 'created_at', 'updated_at'],
            TenantSupportTicketResource::class,
            '-created_at',
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['sometimes', Rule::in(TenantSupportTicketService::ALLOWED_TYPES)],
            'priority' => ['sometimes', Rule::in(['critical', 'high', 'medium', 'low'])],
            'subject' => ['required', 'string', 'max:500'],
            'body' => ['sometimes', 'string', 'min:1'],
        ]);

        $account = $this->service->resolveAccountOrFail();
        $ticket = $this->service->open($account, $data, $this->user($request));

        return (new TenantSupportTicketResource($ticket))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $id): TenantSupportTicketResource
    {
        $account = $this->service->resolveAccountOrFail();

        return new TenantSupportTicketResource($this->service->find($account, $id));
    }

    public function messages(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:1']]);

        $account = $this->service->resolveAccountOrFail();
        $message = $this->service->reply($account, $id, $data['body'], $this->user($request));

        return (new TicketMessageResource($message))->response()->setStatusCode(201);
    }

    /** Sube un adjunto al ticket (RN-TEN-019). Devuelve su metadato y la URL temporal de descarga. */
    public function storeAttachment(Request $request, string $id): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']]);

        $account = $this->service->resolveAccountOrFail();
        /** @var \Illuminate\Http\UploadedFile $uploaded */
        $uploaded = $request->file('file');
        $file = $this->service->attach($account, $id, $uploaded, $this->user($request));

        return response()->json(['data' => $this->fileData($file)], 201);
    }

    /** Devuelve un adjunto visible del ticket con su URL temporal de descarga. */
    public function showAttachment(Request $request, string $id, string $fileId): JsonResponse
    {
        $account = $this->service->resolveAccountOrFail();
        $file = $this->service->attachment($account, $id, $fileId);

        return response()->json(['data' => $this->fileData($file, true)]);
    }

    /** @return array<string,mixed> */
    private function fileData(\App\Modules\Files\Models\File $file, bool $withUrl = false): array
    {
        $data = [
            'id' => $file->id,
            'original_name' => $file->original_name,
            'mime_type' => $file->mime_type,
            'size_bytes' => $file->size_bytes,
            'created_at' => $file->created_at,
        ];
        if ($withUrl || $file->getAttribute('temporary_url') !== null) {
            $data['temporary_url'] = $file->getAttribute('temporary_url');
        }

        return $data;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
