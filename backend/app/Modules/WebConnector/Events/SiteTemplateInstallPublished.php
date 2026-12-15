<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Sitio instalado desde una plantilla publicado (queda en línea en su URL). (M-WCN §15) */
final class SiteTemplateInstallPublished implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly string $organizationId, public readonly string $id, public readonly string $url) {}
}
