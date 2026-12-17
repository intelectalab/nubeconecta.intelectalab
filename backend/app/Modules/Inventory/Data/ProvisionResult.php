<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Data;

/** Resultado de crear un servidor. `stage` indica en qué paso falló (secret | server). */
final readonly class ProvisionResult
{
    /** @param array<string, mixed> $meta datos propios del conector (p. ej. secret_id) */
    private function __construct(
        public bool $ok,
        public ?string $externalId = null,
        public ?string $error = null,
        public ?string $stage = null,
        public array $meta = [],
    ) {}

    /** @param array<string, mixed> $meta */
    public static function created(string $externalId, array $meta = []): self
    {
        return new self(true, $externalId, null, null, $meta);
    }

    public static function failed(string $stage, string $error): self
    {
        return new self(false, null, $error, $stage);
    }
}
