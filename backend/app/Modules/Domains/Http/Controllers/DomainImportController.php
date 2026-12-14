<?php

declare(strict_types=1);

namespace App\Modules\Domains\Http\Controllers;

use App\Modules\Domains\Services\RegistrarSyncService;
use App\Modules\Providers\Models\ProviderAccount;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;

/** Importa al sistema los dominios que ya existen en la cuenta del registrador. */
final class DomainImportController
{
    public function __construct(private readonly RegistrarSyncService $registrar) {}

    public function store(string $id): JsonResponse
    {
        $account = ProviderAccount::query()->findOrFail($id);
        $result = $this->registrar->importDomains($account);
        if (! ($result['ok'] ?? false)) {
            throw ProblemException::badRequest($result['error'] ?? 'No se pudo importar los dominios.');
        }

        return response()->json(['data' => $result]);
    }
}
