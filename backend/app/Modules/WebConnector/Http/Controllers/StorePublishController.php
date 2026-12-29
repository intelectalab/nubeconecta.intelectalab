<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Controllers;

use App\Modules\WebConnector\Services\StorePublishService;
use Illuminate\Http\JsonResponse;

/**
 * Publicar la tienda en un paso (historia 558): deja la tienda en línea cuando todo está
 * listo para vender, y da su dirección para verla y compartirla. Reusa settings.setting.*.
 */
final class StorePublishController
{
    public function __construct(private readonly StorePublishService $store) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->store->status()]);
    }

    public function publish(): JsonResponse
    {
        return response()->json(['data' => $this->store->publish()]);
    }

    public function unpublish(): JsonResponse
    {
        return response()->json(['data' => $this->store->unpublish()]);
    }
}
