<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Billing\Support\AmountInWords;
use App\Modules\Sales\Http\Resources\ProjectQuoteResource;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Services\ProjectQuoteService;
use App\Modules\Sales\Services\QuoteMailer;
use App\Modules\Work\Contracts\ProjectMilestonePlanner;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\TenantFeatures;
use App\Shared\Pagination\CursorPagination;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Propuestas de proyecto a medida (§30, RN-SAL-012). Las escrituras pasan por el
 * middleware `feature:custom_projects`; las lecturas quedan abiertas solo si la
 * organización ya tiene propuestas (al retirar la función quedan en solo lectura
 * y exportables); sin función y sin propuestas, 403 `feature_not_in_plan`.
 */
final class ProjectQuoteController
{
    private const WITH = ['currentVersion.phases.items', 'currentVersion.clauses', 'currentVersion.scenarios', 'customer:id,code,legal_name,trade_name', 'lead:id,name,company_name', 'brand:id,name', 'owner:id,name'];

    public function __construct(
        private readonly ProjectQuoteService $quotes,
        private readonly TenantFeatures $features,
        private readonly CurrentOrganization $organization,
        private readonly ProjectMilestonePlanner $milestones,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->assertCanRead();
        $request->validate([
            'filter.status' => ['sometimes', Rule::in(Quote::STATUSES)], 'filter.customer_id' => ['sometimes', 'uuid'],
            'filter.brand_id' => ['sometimes', 'uuid'], 'filter.currency' => ['sometimes', Rule::in(['PEN', 'USD'])],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);
        $query = $this->base()->with(self::WITH);
        foreach (['status', 'customer_id', 'brand_id', 'currency'] as $column) {
            $value = $request->input("filter.{$column}");
            if (is_string($value) && $value !== '') { $query->where($column, $value); }
        }
        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $query->where(fn (Builder $w) => $w->where('number', 'ilike', "%{$q}%")
                ->orWhereHas('currentVersion', fn (Builder $v) => $v->where('project_name', 'ilike', "%{$q}%"))
                ->orWhereHas('customer', fn (Builder $c) => $c->where('legal_name', 'ilike', "%{$q}%")->orWhere('trade_name', 'ilike', "%{$q}%"))
                ->orWhereHas('lead', fn (Builder $l) => $l->where('name', 'ilike', "%{$q}%")->orWhere('company_name', 'ilike', "%{$q}%")));
        }

        return CursorPagination::respond($query, $request, ['created_at', 'number', 'status', 'valid_until'], ProjectQuoteResource::class);
    }

    public function show(string $id): ProjectQuoteResource
    {
        $this->assertCanRead();
        $quote = $this->base()->with(self::WITH)->findOrFail($id);
        // Hitos del proyecto creado al aceptar (RN-SAL-014): el panel los lista con este id.
        $quote->work_project_id = $this->milestones->projectIdForQuote($quote->id);

        return new ProjectQuoteResource($quote);
    }

    public function store(Request $request): JsonResponse
    {
        $quote = $this->quotes->create($request->validate($this->quotes->rules()), $request->header('Idempotency-Key'));

        return (new ProjectQuoteResource($quote))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): ProjectQuoteResource
    {
        $quote = $this->quotes->updateDraft($this->base()->findOrFail($id), $request->validate($this->quotes->updateRules()));

        return new ProjectQuoteResource($quote);
    }

    /** Pasa a `sent` y envía el PDF por correo; `meta.email` dice si salió o si no hay a quién escribir. */
    public function send(Request $request, string $id, QuoteMailer $mailer): ProjectQuoteResource
    {
        $data = $request->validate(['version' => ['required', 'integer']]);
        [$quote, $email] = DB::transaction(function () use ($id, $data, $mailer): array {
            $quote = $this->quotes->send($this->base()->findOrFail($id), (int) $data['version']);
            $view = $this->documentData($quote);

            return [$quote, $mailer->deliver($quote, 'sales::project-quote', $view, $this->baseName($view['doc']).'.pdf', 'Propuesta')];
        });

        return (new ProjectQuoteResource($quote))->additional(['meta' => ['email' => $email]]);
    }

    public function accept(Request $request, string $id): ProjectQuoteResource
    {
        $data = $request->validate(['version' => ['required', 'integer'], 'scenario_id' => ['sometimes', 'nullable', 'uuid']]);

        return new ProjectQuoteResource($this->quotes->accept($this->base()->findOrFail($id), (int) $data['version'], $data['scenario_id'] ?? null));
    }

    /** Fija el plano subido en la versión vigente del borrador (`generateQuoteDiagram`, RN-SAL-013). */
    public function diagram(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['source' => ['required', Rule::in(['architecture', 'upload'])], 'file_id' => ['required_if:source,upload', 'nullable', 'uuid']]);
        $file = $this->quotes->setDiagram($this->base()->findOrFail($id), $data);

        return response()->json(['data' => $file]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['version' => ['required', 'integer']]);
        $this->quotes->deleteDraft($this->base()->findOrFail($id), (int) $data['version']);

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> variables de la representación impresa */
    private function documentData(Quote $quote): array
    {
        $doc = $this->quotes->document($quote);

        return ['doc' => $doc, 'quote' => $quote, 'words' => AmountInWords::format($doc['total_minor'], $doc['currency'])];
    }

    /** @param array<string, mixed> $doc */
    private function baseName(array $doc): string
    {
        return 'propuesta-'.($doc['number'] ?? substr((string) $doc['id'], 0, 8));
    }

    /** Representación impresa: `?format=pdf` descarga el PDF; si no, HTML (`?download=1` como adjunto). */
    public function document(Request $request, string $id): Response
    {
        $this->assertCanRead();
        $quote = $this->base()->findOrFail($id);
        $data = $this->documentData($quote);
        $name = $this->baseName($data['doc']);

        if ($request->query('format') === 'pdf') {
            return Pdf::loadView('sales::project-quote', $data)->setPaper('a4')->download($name.'.pdf');
        }

        return response(view('sales::project-quote', $data)->render(), 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$name.'.html"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }

    private function base(): Builder
    {
        return Quote::query()->ofKind('project');
    }

    /** Lectura: con la función, siempre; sin ella, solo si ya existen propuestas (solo lectura). */
    private function assertCanRead(): void
    {
        $org = $this->organization->id();
        if ($org === null || $this->features->has($org, 'custom_projects') || $this->base()->exists()) {
            return;
        }
        $this->features->assertHas('custom_projects', $org);
    }
}
