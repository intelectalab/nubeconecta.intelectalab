<?php

declare(strict_types=1);

namespace App\Modules\Brands\Http\Controllers;

use App\Modules\Brands\Events\DocumentSeriesChanged;
use App\Modules\Brands\Models\DocumentSeries;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Series de boleta y factura en un paso (historia 555): crea B001 (boleta) y F001
 * (factura) activas para la entidad emisora del inquilino, si aún no las tiene. Evita
 * que el inquilino tenga que entender la numeración. Idempotente: si ya hay una serie
 * activa de ese tipo, no crea otra. Reusa brands.document_series.create.
 */
final class DocumentSeriesQuickSetupController extends Controller
{
    /** Tipo de comprobante => letra sugerida para la serie. */
    private const DEFAULTS = ['receipt' => 'B', 'invoice' => 'F'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function suggest(): JsonResponse
    {
        $org = app(CurrentOrganization::class)->id();
        $entity = DB::table('legal_entities')->where('organization_id', $org)->orderBy('created_at')->value('id');
        if ($entity === null) {
            throw ProblemException::badRequest('Registra tus datos fiscales (RUC) antes de crear las series.');
        }

        $created = [];
        foreach (self::DEFAULTS as $type => $letter) {
            if (DocumentSeries::query()->where('legal_entity_id', $entity)->where('document_type', $type)->where('is_active', true)->exists()) {
                continue; // Ya tiene una serie activa de ese tipo: no duplicar.
            }
            $code = $this->freeSeries((string) $entity, $letter);
            $model = DocumentSeries::create(['legal_entity_id' => $entity, 'document_type' => $type, 'series' => $code, 'is_active' => true]);
            DocumentSeriesChanged::dispatch($model->organization_id, $model->getKey(), 'created');
            $this->audit->record('document_series.created', 'document_series', (string) $model->id, null, $model->attributesToArray());
            $created[] = ['type' => $type, 'series' => $code];
        }

        return response()->json(['data' => ['created' => count($created), 'series' => $created]], count($created) > 0 ? 201 : 200);
    }

    /** Primer código libre con esa letra (B001, B002, …) para la entidad, sin chocar con el índice único. */
    private function freeSeries(string $entity, string $letter): string
    {
        for ($n = 1; $n <= 999; $n++) {
            $code = $letter.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
            if (! DocumentSeries::query()->where('legal_entity_id', $entity)->where('series', $code)->exists()) {
                return $code;
            }
        }
        throw ProblemException::badRequest('No hay un código de serie libre; créela manualmente.');
    }
}
