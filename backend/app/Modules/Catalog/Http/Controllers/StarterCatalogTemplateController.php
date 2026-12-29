<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Services\StarterCatalogImporter;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/**
 * Plantillas de catálogo por rubro (historia 552): listar los rubros disponibles e
 * importar uno al catálogo de la organización. Reusa los permisos catalog.product.*
 * (importar un rubro es crear productos). El importador es idempotente.
 */
final class StarterCatalogTemplateController extends Controller
{
    public function __construct(private readonly StarterCatalogImporter $importer) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->importer->available()]);
    }

    public function import(Request $request, string $key): JsonResponse
    {
        $org = app(CurrentOrganization::class)->id();
        $data = $request->validate([
            'brand_id' => ['nullable', 'uuid', Rule::exists('brands', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
        ]);

        $summary = $this->importer->import($key, $data['brand_id'] ?? null);

        return response()->json(['data' => $summary], 201);
    }
}
