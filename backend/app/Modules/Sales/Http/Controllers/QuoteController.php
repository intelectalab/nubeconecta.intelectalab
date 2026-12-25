<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Billing\Support\AmountInWords;
use App\Modules\Sales\Http\Resources\ProjectQuoteResource;
use App\Modules\Sales\Http\Resources\QuoteResource;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Services\QuoteMailer;
use App\Modules\Sales\Services\QuoteService;
use App\Shared\Organization\TenantFeatures;
use App\Shared\Pagination\CursorPagination;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class QuoteController
{
    public function __construct(private readonly QuoteService $quotes) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['sometimes', Rule::in(Quote::STATUSES)], 'filter.customer_id' => ['sometimes', 'uuid'],
            'filter.brand_id' => ['sometimes', 'uuid'], 'filter.currency' => ['sometimes', Rule::in(['PEN', 'USD'])],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);
        $query = Quote::query()->ofKind('standard')->with(['currentVersion.items', 'customer:id,code,legal_name,trade_name', 'lead:id,name,company_name', 'brand:id,name', 'owner:id,name']);
        foreach (['status', 'customer_id', 'brand_id', 'currency'] as $column) {
            $value = $request->input("filter.{$column}");
            if (is_string($value) && $value !== '') { $query->where($column, $value); }
        }
        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $query->where(fn (Builder $w) => $w->where('number', 'ilike', "%{$q}%")
                ->orWhereHas('customer', fn (Builder $c) => $c->where('legal_name', 'ilike', "%{$q}%")->orWhere('trade_name', 'ilike', "%{$q}%"))
                ->orWhereHas('lead', fn (Builder $l) => $l->where('name', 'ilike', "%{$q}%")->orWhere('company_name', 'ilike', "%{$q}%")));
        }
        return CursorPagination::respond($query, $request, ['created_at', 'number', 'status', 'valid_until'], QuoteResource::class);
    }

    /** Conteos para la franja de resumen del listado (org-scopeado por el modelo). */
    public function summary(): JsonResponse
    {
        $row = Quote::query()->ofKind('standard')->selectRaw(
            'count(*) as total,'
            ." count(*) filter (where status = 'draft') as draft,"
            ." count(*) filter (where status = 'sent') as sent,"
            ." count(*) filter (where status = 'accepted') as accepted,"
            ." count(*) filter (where status = 'expired') as expired"
        )->first();

        return response()->json(['data' => [
            'total' => (int) $row->total,
            'draft' => (int) $row->draft,
            'sent' => (int) $row->sent,
            'accepted' => (int) $row->accepted,
            'expired' => (int) $row->expired,
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $quote = $this->quotes->create($request->validate($this->quotes->rules()), $request->header('Idempotency-Key'));
        return (new QuoteResource($quote))->response()->setStatusCode(201);
    }

    public function show(string $id): QuoteResource
    {
        return new QuoteResource(Quote::query()->ofKind('standard')->with(['currentVersion.items', 'customer:id,code,legal_name,trade_name', 'lead:id,name,company_name', 'brand:id,name', 'owner:id,name'])->findOrFail($id));
    }

    public function update(Request $request, string $id): QuoteResource
    {
        $quote = $this->quotes->updateDraft(Quote::query()->ofKind('standard')->findOrFail($id), $request->validate($this->quotes->updateRules()));
        return new QuoteResource($quote);
    }

    /** Pasa a `sent` y envía el PDF por correo; `meta.email` dice si salió o si no hay a quién escribir. */
    public function send(Request $request, string $id, QuoteMailer $mailer): QuoteResource
    {
        $data = $request->validate(['version' => ['required', 'integer']]);
        [$quote, $email] = DB::transaction(function () use ($id, $data, $mailer): array {
            $quote = $this->quotes->send(Quote::query()->ofKind('standard')->findOrFail($id), (int) $data['version']);
            $view = $this->documentData($quote);

            return [$quote, $mailer->deliver($quote, 'sales::quote', $view, $this->baseName($view['doc']).'.pdf', 'Cotización')];
        });

        return (new QuoteResource($quote))->additional(['meta' => ['email' => $email]]);
    }

    /** `acceptQuote`: en una cotización `kind = project` acepta con escenario y crea el proyecto de Work (RN-SAL-014). */
    public function accept(Request $request, string $id): QuoteResource|ProjectQuoteResource
    {
        if (Quote::query()->ofKind('project')->whereKey($id)->exists()) {
            app(TenantFeatures::class)->assertHas('custom_projects');

            return app(ProjectQuoteController::class)->accept($request, $id);
        }
        $data = $request->validate(['version' => ['required', 'integer']]);

        return new QuoteResource($this->quotes->accept(Quote::query()->ofKind('standard')->findOrFail($id), (int) $data['version']));
    }
    public function expire(Request $request, string $id): QuoteResource { $data = $request->validate(['version' => ['required', 'integer']]); return new QuoteResource($this->quotes->expire(Quote::query()->ofKind('standard')->findOrFail($id), (int) $data['version'])); }

    public function reject(Request $request, string $id): QuoteResource
    {
        $data = $request->validate(['version' => ['required', 'integer'], 'reason' => ['required', 'string', 'min:1', 'max:2000']]);
        return new QuoteResource($this->quotes->reject(Quote::query()->ofKind('standard')->findOrFail($id), $data['reason'], (int) $data['version']));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['version' => ['required', 'integer']]);
        $this->quotes->deleteDraft(Quote::query()->ofKind('standard')->findOrFail($id), (int) $data['version']);
        return response()->json(null, 204);
    }

    /** Representación impresa de la cotización: `?format=pdf` descarga el PDF; si no, HTML (`?download=1` como adjunto). */
    public function document(Request $request, string $id): Response
    {
        $quote = Quote::query()->ofKind('standard')->findOrFail($id);
        if ($request->query('format') === 'pdf') {
            return $this->renderPdf($quote);
        }
        return $this->render($quote, $request->boolean('download'));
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
        return 'cotizacion-'.($doc['number'] ?? substr((string) $doc['id'], 0, 8));
    }

    private function render(Quote $quote, bool $download): Response
    {
        $data = $this->documentData($quote);
        $name = $this->baseName($data['doc']).'.html';
        return response(view('sales::quote', $data)->render(), 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }

    /** Cotización como PDF descargable (dompdf, sin binarios externos). */
    private function renderPdf(Quote $quote): Response
    {
        $data = $this->documentData($quote);
        $name = $this->baseName($data['doc']).'.pdf';
        return Pdf::loadView('sales::quote', $data)->setPaper('a4')->download($name);
    }
}
