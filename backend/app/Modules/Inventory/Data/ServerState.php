<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Data;

/** Estado normalizado de un servidor: pending, running, stopped, error, deleted, unknown. */
final readonly class ServerState
{
    public function __construct(public bool $ok, public string $status = 'unknown', public ?string $ipv4 = null, public ?string $error = null) {}
}
