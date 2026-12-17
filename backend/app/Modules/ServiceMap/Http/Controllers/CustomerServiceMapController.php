<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Http\Controllers;

use App\Modules\ServiceMap\Http\Resources\ClientProjectMapResource;
use App\Modules\ServiceMap\Services\ServiceMapBuilder;
use Illuminate\Http\JsonResponse;

final class CustomerServiceMapController
{
    public function __construct(private readonly ServiceMapBuilder $builder) {}

    public function show(string $id): JsonResponse
    {
        $map = $this->builder->forCustomer($id);

        return response()->json([
            'data' => ClientProjectMapResource::collection($map)->resolve(),
            'meta' => ['count' => count($map)],
        ]);
    }
}
