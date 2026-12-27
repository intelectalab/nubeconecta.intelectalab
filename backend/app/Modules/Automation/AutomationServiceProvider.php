<?php

declare(strict_types=1);

namespace App\Modules\Automation;

use App\Modules\Automation\Contracts\ExportRequester;
use App\Modules\Automation\Contracts\MigrationTarget;
use App\Modules\Automation\Contracts\ReportExporter;
use App\Modules\Automation\Contracts\RichTextSanitizer;
use App\Modules\Automation\Contracts\RichTextVersions;
use App\Modules\Automation\Services\ExportService;
use App\Modules\Automation\Services\HtmlRichTextSanitizer;
use App\Modules\Automation\Services\OutboundWebhookDispatcher;
use App\Modules\Automation\Services\Readers\CsvBundleReader;
use App\Modules\Automation\Services\Readers\ExternalSourceReaderFactory;
use App\Modules\Automation\Services\Readers\WhmReader;
use App\Modules\Automation\Services\ReportExporterRegistry;
use App\Modules\Automation\Services\RichTextService;
use App\Modules\Automation\Services\StagedMigrationTarget;
use App\Shared\Webhooks\OutboundWebhookForwarder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class AutomationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(RichTextSanitizer::class, HtmlRichTextSanitizer::class);
        $this->app->scoped(RichTextVersions::class, RichTextService::class);

        // Motor de exportaciones: cada módulo registra su generador con la etiqueta del contrato.
        $this->app->bind(ExportRequester::class, ExportService::class);
        $this->app->bind(ReportExporterRegistry::class, fn ($app) => new ReportExporterRegistry($app->tagged(ReportExporter::TAG)));

        // Reenvío real de la auditoría a los webhooks salientes (reemplaza el no-op de Shared).
        $this->app->bind(OutboundWebhookForwarder::class, OutboundWebhookDispatcher::class);

        // Migración desde otros sistemas (AUT §28). Los lectores de origen se
        // registran aquí; añadir WHMCS/WHM/API a medida es sumar a esta lista.
        $this->app->bind(ExternalSourceReaderFactory::class, fn ($app) => new ExternalSourceReaderFactory([
            $app->make(CsvBundleReader::class),
            $app->make(WhmReader::class),
        ]));
        // Destino por etapas hasta que cada módulo provea su MigrationTarget real.
        $this->app->bind(MigrationTarget::class, StagedMigrationTarget::class);
    }

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(__DIR__.'/routes/api.php');
        }
    }
}
