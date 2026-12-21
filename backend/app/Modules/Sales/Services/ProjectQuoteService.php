<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Events\ProjectQuoteAccepted;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Models\ProposalClause;
use App\Modules\Sales\Models\QuoteClause;
use App\Modules\Sales\Models\QuotePhase;
use App\Modules\Sales\Models\QuotePhaseItem;
use App\Modules\Sales\Models\QuoteScenario;
use App\Modules\Sales\Models\QuoteVersion;
use App\Modules\Work\Contracts\ProjectMilestonePlanner;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;
use Illuminate\Validation\Rule;

/**
 * Propuesta de proyecto a medida (docs/00 §30, RN-SAL-012): cotización `kind = project`
 * con fases y alcance. Reutiliza numeración, transiciones, concurrencia y auditoría de
 * QuoteService, pero no admite ítems de catálogo: el total de la versión es la suma de
 * los montos de sus fases (`one_time_total_minor`; sin recurrentes ni IGV).
 */
class ProjectQuoteService extends QuoteService
{
    /** Tipos de archivo admitidos como plano subido (los mismos que acepta el módulo Files). */
    private const DIAGRAM_MIMES = ['image/png', 'image/jpeg', 'image/webp', 'application/pdf'];

    /** Imágenes que el PDF incrusta; un plano en PDF se cita por nombre. */
    private const DIAGRAM_EMBEDDABLE = ['image/png', 'image/jpeg', 'image/webp'];

    /** Campos de cabecera del proyecto guardados en cada versión. */
    private const HEADER = ['project_name', 'service_label', 'modality', 'issued_on', 'revised_on'];

    public function __construct(AuditLogger $audit, CurrentOrganization $organization, private readonly ProjectMilestonePlanner $planner)
    {
        parent::__construct($audit, $organization);
    }

    /**
     * Acepta la propuesta (sent → accepted, RN-SAL-014): exige el escenario elegido si la versión tiene escenarios,
     * lo guarda en `accepted_scenario_id` y pide a Work (contrato `ProjectMilestonePlanner`) el proyecto con un
     * hito por fase. Todo en una transacción; un reintento no crea otro proyecto (idempotente por `quote_id`).
     */
    public function accept(Quote $quote, int $version, ?string $scenarioId = null): Quote
    {
        return DB::transaction(function () use ($quote, $version, $scenarioId): Quote {
            $locked = Quote::query()->lockForUpdate()->findOrFail($quote->id);
            if ($locked->kind !== 'project') {
                throw ProblemException::validation(['kind' => ['La cotización no es una propuesta de proyecto.']]);
            }
            $current = QuoteVersion::query()->where('quote_id', $locked->id)->where('version_number', $locked->current_version)->with(['phases', 'scenarios'])->firstOrFail();
            if ($current->scenarios->isNotEmpty()) {
                if ($scenarioId === null || ! $current->scenarios->contains('id', $scenarioId)) {
                    throw ProblemException::validation(['scenario_id' => ['Elige uno de los escenarios de la propuesta para aceptarla.']]);
                }
            } elseif ($scenarioId !== null) {
                throw ProblemException::validation(['scenario_id' => ['La propuesta no tiene escenarios.']]);
            }

            $accepted = $this->transition($locked, $version, 'sent', 'accepted', ['accepted_at' => now(), 'accepted_scenario_id' => $scenarioId], 'quote.accepted', ['scenario_id' => $scenarioId]);

            $result = $this->planner->planFromQuote([
                'quote_id' => $accepted->id, 'code' => $accepted->number, 'name' => $current->project_name ?: $accepted->number,
                'customer_id' => $accepted->customer_id, 'owner_id' => $accepted->owner_id,
                'support_days_per_phase' => $current->support_days_per_phase, 'golive_support_months' => $current->golive_support_months,
                'phases' => $current->phases->sortBy([['sort_order', 'asc'], ['code', 'asc']])->map(fn (QuotePhase $p): array => [
                    'quote_phase_id' => $p->id, 'name' => $p->name, 'sort_order' => (int) $p->sort_order, 'activation' => $p->activation,
                    'hours' => $p->hours === null ? null : (string) $p->hours, 'amount_minor' => (int) $p->amount_minor, 'currency' => trim((string) $p->currency),
                ])->values()->all(),
            ]);
            $this->audit->record('quote.project_created', 'quote', $accepted->id, null, ['work_project_id' => $result['work_project_id'], 'milestones' => $result['milestone_count']], [], $accepted->customer_id);
            ProjectQuoteAccepted::dispatch((string) $accepted->organization_id, $accepted->id, $result['work_project_id']);

            return $accepted;
        });
    }

    public function rules(): array
    {
        $rules = array_filter(parent::rules(), fn (string $key): bool => ! str_starts_with($key, 'items'), ARRAY_FILTER_USE_KEY);

        return $rules + $this->headerRules() + $this->catalogProhibitions() + ['phases' => ['required', 'array', 'min:1', 'max:30']] + $this->phaseRules() + $this->clauseRules() + $this->scenarioRules() + $this->supportRules();
    }

    public function updateRules(): array
    {
        $rules = array_filter(parent::updateRules(), fn (string $key): bool => ! str_starts_with($key, 'items'), ARRAY_FILTER_USE_KEY);
        $rules['phases'] = ['sometimes', 'array', 'min:1', 'max:30'];

        return $rules + $this->headerRules(true) + $this->catalogProhibitions() + $this->phaseRules() + $this->clauseRules() + $this->scenarioRules() + $this->supportRules();
    }

    /** @return array<string, mixed> */
    private function headerRules(bool $sometimes = false): array
    {
        $lead = $sometimes ? ['sometimes', 'nullable'] : ['nullable'];

        return [
            'project_name' => [...$lead, 'string', 'max:200'],
            'service_label' => [...$lead, 'string', 'max:200'],
            'modality' => [...$lead, 'string', 'max:200'],
            'issued_on' => [...$lead, 'date'],
            'revised_on' => [...$lead, 'date'],
        ];
    }

    /** Una propuesta de proyecto no lleva productos ni planes del catálogo (RN-SAL-012): 422. */
    private function catalogProhibitions(): array
    {
        return [
            'items' => ['prohibited'], 'product_id' => ['prohibited'], 'plan_id' => ['prohibited'],
            'phases.*.product_id' => ['prohibited'], 'phases.*.plan_id' => ['prohibited'],
        ];
    }

    /** Condiciones copiadas a la propuesta (RN-SAL-015); `proposal_clause_id` es solo rastro del origen. @return array<string, mixed> */
    private function clauseRules(): array
    {
        return [
            'clauses' => ['sometimes', 'array', 'max:200'],
            'clauses.*.kind' => ['required', Rule::in(ProposalClause::KINDS)],
            'clauses.*.body' => ['required', 'string', 'min:1', 'max:5000'],
            'clauses.*.sort_order' => ['sometimes', 'integer', 'min:0'],
            'clauses.*.proposal_clause_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    /** Soporte por propuesta (RN-WRK-004); si no llega, se toma el ajuste. @return array<string, mixed> */
    private function supportRules(): array
    {
        return [
            'support_days_per_phase' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:3650'],
            'golive_support_months' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:120'],
        ];
    }

    /**
     * Escenarios a elegir (§30): informan al cliente, no suman al total. El consumo del proveedor
     * (cualquier moneda ISO) lo factura el proveedor. A lo sumo uno recomendado: se valida en el servicio.
     *
     * @return array<string, mixed>
     */
    private function scenarioRules(): array
    {
        return [
            'scenarios' => ['sometimes', 'array', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                $scenarios = array_filter((array) $value, 'is_array');
                if (count(array_filter($scenarios, fn (array $s): bool => filter_var($s['is_recommended'] ?? false, FILTER_VALIDATE_BOOLEAN))) > 1) {
                    $fail('Solo un escenario puede ser el recomendado.');
                }
                foreach ($scenarios as $s) {
                    $min = $s['provider_estimate_min'] ?? null;
                    $max = $s['provider_estimate_max'] ?? null;
                    if (is_array($min) && is_array($max) && isset($min['amount_minor'], $max['amount_minor'])) {
                        if (($min['currency'] ?? null) !== ($max['currency'] ?? null)) {
                            $fail('El rango de consumo del proveedor debe usar una sola moneda.');
                        } elseif ((int) $min['amount_minor'] > (int) $max['amount_minor']) {
                            $fail('El consumo mínimo estimado no puede superar al máximo.');
                        }
                    }
                }
            }],
            'scenarios.*.name' => ['required', 'string', 'max:200'],
            'scenarios.*.mechanism' => ['nullable', 'string', 'max:2000'],
            'scenarios.*.service_amount' => ['required', 'array'],
            'scenarios.*.service_amount.amount_minor' => ['required', 'integer', 'min:0'],
            'scenarios.*.service_amount.currency' => ['sometimes', Rule::in(['PEN', 'USD'])],
            'scenarios.*.provider_estimate_min' => ['nullable', 'array'],
            'scenarios.*.provider_estimate_min.amount_minor' => ['required_with:scenarios.*.provider_estimate_min.currency', 'integer', 'min:0'],
            'scenarios.*.provider_estimate_min.currency' => ['required_with:scenarios.*.provider_estimate_min.amount_minor', 'string', 'regex:/^[A-Z]{3}$/'],
            'scenarios.*.provider_estimate_max' => ['nullable', 'array'],
            'scenarios.*.provider_estimate_max.amount_minor' => ['required_with:scenarios.*.provider_estimate_max.currency', 'integer', 'min:0'],
            'scenarios.*.provider_estimate_max.currency' => ['required_with:scenarios.*.provider_estimate_max.amount_minor', 'string', 'regex:/^[A-Z]{3}$/'],
            'scenarios.*.provider_period' => ['nullable', Rule::in(QuoteScenario::PERIODS)],
            'scenarios.*.note' => ['nullable', 'string', 'max:2000'],
            'scenarios.*.is_recommended' => ['sometimes', 'boolean'],
            'scenarios.*.sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    /** @return array<string, mixed> */
    private function phaseRules(): array
    {
        return [
            'phases.*.name' => ['required', 'string', 'max:200'],
            'phases.*.summary' => ['nullable', 'string', 'max:2000'],
            'phases.*.min_weeks' => ['nullable', 'integer', 'min:0', 'max:520'],
            'phases.*.max_weeks' => ['nullable', 'integer', 'min:0', 'max:520', 'gte:phases.*.min_weeks'],
            'phases.*.hours' => ['nullable', 'numeric', 'min:0', 'max:999999', 'decimal:0,2'],
            'phases.*.amount_minor' => ['required', 'integer', 'min:0'],
            'phases.*.activation' => ['required', Rule::in(QuotePhase::ACTIVATIONS)],
            'phases.*.trigger_description' => ['nullable', 'string', 'max:2000', 'required_if:phases.*.activation,on_trigger'],
            'phases.*.items' => ['sometimes', 'array', 'max:100'],
            'phases.*.items.*.component' => ['required', 'string', 'max:300'],
            'phases.*.items.*.activities' => ['required', 'string', 'max:5000'],
            'phases.*.items.*.hours' => ['nullable', 'numeric', 'min:0', 'max:999999', 'decimal:0,2'],
        ];
    }

    /** @param array<string, mixed> $data */
    public function create(array $data, ?string $idempotencyKey = null): Quote
    {
        $this->assertParty($data['customer_id'] ?? null, $data['lead_id'] ?? null);
        $phases = array_values($data['phases']);
        $total = $this->phasesTotal($phases);

        return DB::transaction(function () use ($data, $phases, $total): Quote {
            $quote = new Quote;
            $quote->forceFill([
                'number' => $this->nextNumber(), 'brand_id' => $data['brand_id'], 'customer_id' => $data['customer_id'] ?? null,
                'lead_id' => $data['lead_id'] ?? null, 'owner_id' => $data['owner_id'] ?? null, 'currency' => $data['currency'],
                'valid_until' => $data['valid_until'] ?? null, 'kind' => 'project', 'status' => 'draft', 'current_version' => 1,
            ])->save();
            $version = $this->createProjectVersion($quote, 1, $data, $total);
            $this->createPhases($version, $phases);
            $this->createClauses($version, array_values($data['clauses'] ?? []));
            $this->createScenarios($version, array_values($data['scenarios'] ?? []));
            $this->audit->record('quote.created', 'quote', $quote->id, null, $this->auditState($quote, $version, $this->totalsArray($total)) + ['kind' => 'project'], [], $quote->customer_id);

            return $this->loaded($quote);
        });
    }

    /** Edita la propuesta: crea una versión nueva; si no llegan `phases`, copia las de la vigente. @param array<string, mixed> $data */
    public function updateDraft(Quote $quote, array $data): Quote
    {
        return DB::transaction(function () use ($quote, $data): Quote {
            $quote = Quote::query()->lockForUpdate()->findOrFail($quote->id);
            VersionGuard::check($quote, $data['version']);
            if ($quote->kind !== 'project') {
                throw ProblemException::validation(['kind' => ['La cotización no es una propuesta de proyecto.']]);
            }
            if ($quote->status !== 'draft') {
                throw new ProblemException(409, 'invalid_transition', 'Solo se edita una cotización en borrador.', ['status' => $quote->status]);
            }
            $customerId = array_key_exists('customer_id', $data) ? $data['customer_id'] : $quote->customer_id;
            $leadId = array_key_exists('lead_id', $data) ? $data['lead_id'] : $quote->lead_id;
            $this->assertParty($customerId, $leadId);

            $previous = $quote->currentVersion()->with(['phases.items', 'clauses', 'scenarios'])->first();
            $before = $quote->attributesToArray() + ['current_version_data' => $previous?->attributesToArray()];
            $phases = array_values($data['phases'] ?? $this->phasesAsInput($previous));
            if ($phases === []) {
                throw ProblemException::validation(['phases' => ['La propuesta necesita al menos una fase.']]);
            }
            $total = $this->phasesTotal($phases);
            $currency = $data['currency'] ?? $quote->currency;

            $quote->forceFill([
                'customer_id' => $customerId, 'lead_id' => $leadId, 'owner_id' => array_key_exists('owner_id', $data) ? $data['owner_id'] : $quote->owner_id,
                'currency' => $currency, 'valid_until' => array_key_exists('valid_until', $data) ? $data['valid_until'] : $quote->valid_until,
                'current_version' => $quote->current_version + 1,
            ])->save();

            $carry = ['support_days_per_phase' => $previous?->support_days_per_phase, 'golive_support_months' => $previous?->golive_support_months, 'currency' => $currency, 'valid_until' => $quote->valid_until, 'locale' => $previous?->locale ?? 'es', 'terms' => $previous?->terms, 'diagram_file_id' => $previous?->diagram_file_id];
            foreach (self::HEADER as $field) {
                $carry[$field] = $previous?->{$field};
            }
            $version = $this->createProjectVersion($quote, $quote->current_version, $data + $carry, $total);
            $this->createPhases($version, $phases);
            $this->createClauses($version, array_values($data['clauses'] ?? $this->clausesAsInput($previous)));
            $this->createScenarios($version, array_values($data['scenarios'] ?? $this->scenariosAsInput($previous)));
            $this->audit->record('quote.updated', 'quote', $quote->id, $before, $this->auditState($quote, $version, $this->totalsArray($total)) + ['kind' => 'project'], [], $quote->customer_id);

            return $this->loaded($quote);
        });
    }

    public function document(Quote $quote): array
    {
        $quote->loadMissing(['currentVersion.phases.items', 'currentVersion.clauses', 'currentVersion.scenarios']);
        $version = $quote->currentVersion;
        $doc = parent::document($quote);

        $phases = ($version?->phases ?? collect())->map(fn (QuotePhase $p): array => [
            'id' => $p->id, 'code' => (int) $p->code, 'name' => $p->name, 'summary' => $p->summary,
            'min_weeks' => $p->min_weeks, 'max_weeks' => $p->max_weeks, 'hours' => $p->hours === null ? null : (string) $p->hours,
            'amount_minor' => (int) $p->amount_minor, 'activation' => $p->activation, 'trigger_description' => $p->trigger_description,
            'items' => $p->items->map(fn (QuotePhaseItem $i): array => [
                'component' => $i->component, 'activities' => $i->activities, 'hours' => $i->hours === null ? null : (string) $i->hours,
            ])->values()->all(),
        ])->values()->all();

        $conditional = array_sum(array_map(fn (array $p): int => $p['activation'] === 'always' ? 0 : $p['amount_minor'], $phases));
        $doc['kind'] = 'project';
        $doc['project'] = [
            'name' => $version?->project_name, 'service_label' => $version?->service_label, 'modality' => $version?->modality,
            'issued_on' => $version?->issued_on?->toDateString(), 'revised_on' => $version?->revised_on?->toDateString(),
        ];
        $doc['phases'] = $phases;
        $doc['clauses'] = ($version?->clauses ?? collect())->groupBy('kind')->map(
            fn ($rows): array => $rows->map(fn (QuoteClause $c): string => $c->body)->values()->all(),
        )->all();
        $doc['diagram'] = $this->diagramForDocument($version?->diagram_file_id);
        $doc['scenarios'] = ($version?->scenarios ?? collect())->map(fn (QuoteScenario $s): array => [
            'id' => $s->id, 'name' => $s->name, 'mechanism' => $s->mechanism,
            'service_amount_minor' => (int) $s->service_amount_minor, 'currency' => trim((string) $s->currency),
            'provider_estimate_min_minor' => $s->provider_estimate_min_minor, 'provider_estimate_max_minor' => $s->provider_estimate_max_minor,
            'provider_currency' => $s->provider_currency === null ? null : trim((string) $s->provider_currency), 'provider_period' => $s->provider_period,
            'provider_billed_by_provider' => true, // lo factura el proveedor; no suma al total
            'note' => $s->note, 'is_recommended' => (bool) $s->is_recommended,
        ])->values()->all();
        $doc['support'] = ['days_per_phase' => $version?->support_days_per_phase, 'golive_months' => $version?->golive_support_months];
        $doc['conditional_subtotal_minor'] = $conditional;
        $doc['committed_subtotal_minor'] = $doc['total_minor'] - $conditional;
        $doc['total_weeks_min'] = $this->sumWeeks($phases, 'min_weeks');
        $doc['total_weeks_max'] = $this->sumWeeks($phases, 'max_weeks');
        $doc['total_hours'] = $this->sumHours($phases);

        return $doc;
    }

    /**
     * Plano subido de la propuesta (RN-SAL-013, `generateQuoteDiagram` con source = upload): se fija en la
     * versión vigente del borrador y queda congelado al enviarla (editar crea una versión nueva que lo arrastra).
     * El origen `architecture` depende del mapa de servicios (RN-MAP-013) y todavía no está disponible.
     *
     * @param array{source: string, file_id?: ?string} $data
     * @return array<string, mixed> Datos públicos del archivo
     */
    public function setDiagram(Quote $quote, array $data): array
    {
        if (($data['source'] ?? null) !== 'upload') {
            throw ProblemException::validation(['source' => ['Solo se admite un plano subido; dibujarlo desde una arquitectura aún no está disponible.']]);
        }
        $org = $this->organization->id();
        $file = DB::table('files')->where('id', $data['file_id'] ?? null)->where('organization_id', $org)->whereNull('deleted_at')->first();
        if ($file === null) {
            throw ProblemException::validation(['file_id' => ['El archivo del plano no existe.']]);
        }
        if (! in_array($file->mime_type, self::DIAGRAM_MIMES, true) || $file->scan_status === 'infected') {
            throw ProblemException::validation(['file_id' => ['El plano debe ser una imagen (PNG, JPG, WEBP) o un PDF sin riesgos detectados.']]);
        }

        return DB::transaction(function () use ($quote, $file): array {
            $quote = Quote::query()->lockForUpdate()->findOrFail($quote->id);
            if ($quote->kind !== 'project') {
                throw ProblemException::validation(['kind' => ['La cotización no es una propuesta de proyecto.']]);
            }
            if ($quote->status !== 'draft') {
                throw new ProblemException(409, 'invalid_transition', 'El plano de una propuesta enviada está congelado: edite una versión nueva.', ['status' => $quote->status]);
            }
            $version = $quote->currentVersion()->lockForUpdate()->firstOrFail();
            $before = ['diagram_file_id' => $version->diagram_file_id];
            $version->forceFill(['diagram_file_id' => $file->id])->save();
            $this->audit->record('quote.diagram_set', 'quote', $quote->id, $before, ['diagram_file_id' => $file->id, 'version_id' => $version->id, 'current_version' => $quote->current_version], [], $quote->customer_id);

            return [
                'id' => $file->id, 'original_name' => $file->original_name, 'mime_type' => $file->mime_type,
                'size_bytes' => (int) $file->size_bytes, 'scan_status' => $file->scan_status,
            ];
        });
    }

    /** @return array{file_id:string,name:string,mime_type:string,data_uri:?string}|null */
    private function diagramForDocument(?string $fileId): ?array
    {
        if ($fileId === null) {
            return null;
        }
        $file = DB::table('files')->where('id', $fileId)->where('organization_id', $this->organization->id())->first();
        if ($file === null) {
            return null;
        }
        $uri = null;
        if (in_array($file->mime_type, self::DIAGRAM_EMBEDDABLE, true)) {
            try {
                $uri = 'data:'.$file->mime_type.';base64,'.base64_encode((string) Storage::disk((string) $file->disk)->get((string) $file->path));
            } catch (Throwable) {
                $uri = null;
            }
        }

        return ['file_id' => $file->id, 'name' => $file->original_name, 'mime_type' => $file->mime_type, 'data_uri' => $uri];
    }

    protected function loaded(Quote $quote): Quote
    {
        return parent::loaded($quote)->load(['currentVersion.phases.items', 'currentVersion.clauses', 'currentVersion.scenarios']);
    }

    /** @param list<array<string, mixed>> $phases */
    private function phasesTotal(array $phases): int
    {
        return array_sum(array_map(fn (array $p): int => (int) $p['amount_minor'], $phases));
    }

    /** @return array{one_time_total_minor:int,recurring_total_minor:int,tax_minor:int} */
    private function totalsArray(int $total): array
    {
        return ['one_time_total_minor' => $total, 'recurring_total_minor' => 0, 'tax_minor' => 0];
    }

    /** @param list<array<string, mixed>> $phases */
    private function sumWeeks(array $phases, string $key): ?int
    {
        $values = array_filter(array_column($phases, $key), fn ($v) => $v !== null);

        return $values === [] ? null : (int) array_sum($values);
    }

    /** @param list<array<string, mixed>> $phases */
    private function sumHours(array $phases): ?string
    {
        $values = array_filter(array_column($phases, 'hours'), fn ($v) => $v !== null);

        return $values === [] ? null : number_format((float) array_sum(array_map('floatval', $values)), 2, '.', '');
    }

    /** @param array<string, mixed> $data */
    private function createProjectVersion(Quote $quote, int $number, array $data, int $total): QuoteVersion
    {
        $settings = app(SettingsReader::class);
        $version = new QuoteVersion;
        $version->forceFill(array_merge([
            'quote_id' => $quote->id, 'version_number' => $number, 'locale' => $data['locale'] ?? 'es',
            'currency' => $data['currency'] ?? $quote->currency, 'valid_until' => $data['valid_until'] ?? $quote->valid_until,
            'one_time_total_minor' => $total, 'recurring_total_minor' => 0, 'tax_minor' => 0,
            'terms' => $data['terms'] ?? null, 'change_note' => $data['change_note'] ?? null,
            'diagram_file_id' => $data['diagram_file_id'] ?? null,
            'support_days_per_phase' => $data['support_days_per_phase'] ?? $settings->int('sales.project_quotes.support_days_per_phase', 7),
            'golive_support_months' => $data['golive_support_months'] ?? $settings->int('sales.project_quotes.golive_support_months', 3),
        ], array_fill_keys(self::HEADER, null), array_intersect_key($data, array_flip(self::HEADER))))->save();

        return $version;
    }

    /** @param list<array<string, mixed>> $phases */
    private function createPhases(QuoteVersion $version, array $phases): void
    {
        foreach (array_values($phases) as $sort => $data) {
            $phase = new QuotePhase;
            $phase->forceFill([
                'quote_version_id' => $version->id, 'code' => $sort + 1, 'name' => $data['name'], 'summary' => $data['summary'] ?? null,
                'min_weeks' => $data['min_weeks'] ?? null, 'max_weeks' => $data['max_weeks'] ?? null, 'hours' => $data['hours'] ?? null,
                'amount_minor' => (int) $data['amount_minor'], 'currency' => $version->currency, 'activation' => $data['activation'],
                'trigger_description' => $data['activation'] === 'on_trigger' ? $data['trigger_description'] : ($data['trigger_description'] ?? null),
                'sort_order' => $sort,
            ])->save();
            foreach (array_values($data['items'] ?? []) as $itemSort => $item) {
                $row = new QuotePhaseItem;
                $row->forceFill([
                    'quote_phase_id' => $phase->id, 'component' => $item['component'], 'activities' => $item['activities'],
                    'hours' => $item['hours'] ?? null, 'sort_order' => $itemSort,
                ])->save();
            }
        }
    }

    /** @param list<array<string, mixed>> $clauses */
    private function createClauses(QuoteVersion $version, array $clauses): void
    {
        foreach ($clauses as $i => $data) {
            $row = new QuoteClause;
            $row->forceFill([
                'quote_version_id' => $version->id, 'proposal_clause_id' => $data['proposal_clause_id'] ?? null,
                'kind' => $data['kind'], 'body' => $data['body'], 'sort_order' => $data['sort_order'] ?? $i,
            ])->save();
        }
    }

    /** @param list<array<string, mixed>> $scenarios */
    private function createScenarios(QuoteVersion $version, array $scenarios): void
    {
        foreach ($scenarios as $i => $data) {
            $min = $data['provider_estimate_min'] ?? null;
            $max = $data['provider_estimate_max'] ?? null;
            $row = new QuoteScenario;
            $row->forceFill([
                'quote_version_id' => $version->id, 'name' => $data['name'], 'mechanism' => $data['mechanism'] ?? null,
                'service_amount_minor' => (int) $data['service_amount']['amount_minor'],
                'currency' => $data['service_amount']['currency'] ?? $version->currency,
                'provider_estimate_min_minor' => $min === null ? null : (int) $min['amount_minor'],
                'provider_estimate_max_minor' => $max === null ? null : (int) $max['amount_minor'],
                'provider_currency' => ($min['currency'] ?? $max['currency'] ?? null),
                'provider_period' => $data['provider_period'] ?? null, 'note' => $data['note'] ?? null,
                'is_recommended' => (bool) ($data['is_recommended'] ?? false), 'sort_order' => $data['sort_order'] ?? $i,
            ])->save();
        }
    }

    /** @return list<array<string, mixed>> */
    private function scenariosAsInput(?QuoteVersion $version): array
    {
        return ($version?->scenarios ?? collect())->map(fn (QuoteScenario $s): array => [
            'name' => $s->name, 'mechanism' => $s->mechanism,
            'service_amount' => ['amount_minor' => (int) $s->service_amount_minor, 'currency' => trim((string) $s->currency)],
            'provider_estimate_min' => $s->provider_estimate_min_minor === null ? null : ['amount_minor' => $s->provider_estimate_min_minor, 'currency' => trim((string) $s->provider_currency)],
            'provider_estimate_max' => $s->provider_estimate_max_minor === null ? null : ['amount_minor' => $s->provider_estimate_max_minor, 'currency' => trim((string) $s->provider_currency)],
            'provider_period' => $s->provider_period, 'note' => $s->note, 'is_recommended' => (bool) $s->is_recommended, 'sort_order' => $s->sort_order,
        ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function clausesAsInput(?QuoteVersion $version): array
    {
        return ($version?->clauses ?? collect())->map(fn (QuoteClause $c): array => [
            'kind' => $c->kind, 'body' => $c->body, 'sort_order' => $c->sort_order, 'proposal_clause_id' => $c->proposal_clause_id,
        ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function phasesAsInput(?QuoteVersion $version): array
    {
        return ($version?->phases ?? collect())->map(fn (QuotePhase $p): array => [
            'name' => $p->name, 'summary' => $p->summary, 'min_weeks' => $p->min_weeks, 'max_weeks' => $p->max_weeks,
            'hours' => $p->hours, 'amount_minor' => (int) $p->amount_minor, 'activation' => $p->activation,
            'trigger_description' => $p->trigger_description,
            'items' => $p->items->map(fn (QuotePhaseItem $i): array => ['component' => $i->component, 'activities' => $i->activities, 'hours' => $i->hours])->values()->all(),
        ])->values()->all();
    }
}
