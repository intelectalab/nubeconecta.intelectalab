<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Data;

/** Orden de creación ya traducida con la ficha del plan (docs/08, CreateServer). */
final readonly class CreateServer
{
    public function __construct(
        public string $planRef,
        public string $imageRef,
        public string $region,
        public int $periodMonths,
        public string $hostname,
        public string $secretName,
        public string $rootUser,
        /** Clave root en claro: solo vive en memoria; nunca se registra. */
        public string $rootPassword,
    ) {}
}
