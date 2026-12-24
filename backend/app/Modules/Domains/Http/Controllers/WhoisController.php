<?php

declare(strict_types=1);

namespace App\Modules\Domains\Http\Controllers;

use App\Modules\Domains\Models\Domain;
use App\Modules\Domains\Models\WhoisLookup;
use App\Modules\Domains\Services\Whois\DomainName;
use App\Modules\Domains\Services\Whois\WhoisService;
use App\Modules\WebConnector\Services\Domains\DomainPriceCatalog;
use App\Shared\Contracts\AccessControl;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;

/** WHOIS del panel: consulta interna y uso del buscador de las webs (P-DOM-08 y P-DOM-09). */
final class WhoisController
{
    /** Soporte y administración (dominios) o Ventas (catálogo de extensiones). */
    private const TOOL_PERMISSIONS = ['domains.whois_lookup.view', 'catalog.domain_extension.view'];

    public function search(Request $request, AccessControl $access, WhoisService $whois, DomainPriceCatalog $catalog, CurrentOrganization $organization): JsonResponse
    {
        $user = $request->user();
        if (array_filter(self::TOOL_PERMISSIONS, fn (string $p) => $access->allows($user, $p)) === []) {
            throw ProblemException::forbidden();
        }
        $data = $request->validate(['domain' => ['required', 'string', 'max:253'], 'currency' => ['sometimes', 'in:PEN,USD']]);
        [$label, $typed] = DomainName::split($data['domain']);
        $prices = [];
        foreach ($catalog->prices((string) $organization->id(), $data['currency'] ?? 'PEN') as $row) {
            $prices[$row['tld']] = $row;
        }
        // Con extensión se consulta solo esa, aunque no se venda; sin ella, las destacadas.
        $tlds = $typed !== null ? [$typed] : (array_keys(array_filter($prices, fn (array $p) => $p['featured'])) ?: array_slice(array_keys($prices), 0, 4) ?: ['pe', 'com.pe', 'com']);
        $own = $access->allows($user, 'domains.domain.view')
            ? Domain::query()->with('customer:id,legal_name,trade_name')->whereIn('name', array_map(fn ($t) => $label.'.'.$t, $tlds))->get()->keyBy('name') : collect();

        $results = [];
        foreach (array_slice($tlds, 0, 8) as $tld) {
            $r = $whois->lookup($label, $tld);
            $domain = $own->get($label.'.'.$tld);
            $results[] = [
                'domain' => $label.'.'.$tld, 'tld' => $tld, 'status' => $r['status'], 'whois' => $r['whois'], 'protocol' => $r['protocol'],
                'source' => $r['cached'] ? 'cache' : 'registry', 'response_ms' => $r['ms'], 'checked_at' => $r['checked_at'],
                'price' => isset($prices[$tld]) ? ['currency' => $prices[$tld]['currency'], 'register_minor' => $prices[$tld]['register_minor'], 'renew_minor' => $prices[$tld]['renew_minor'], 'transfer_minor' => $prices[$tld]['transfer_minor']] : null,
                'managed' => $domain === null ? null : ['id' => $domain->id, 'customer' => $domain->customer === null ? null : ['id' => $domain->customer->id, 'name' => $domain->customer->trade_name ?: $domain->customer->legal_name]],
            ];
        }

        return response()->json(['data' => $results]);
    }

    public function lookups(Request $request): JsonResponse
    {
        $request->validate([
            'filter.brand_id' => ['sometimes', 'uuid'], 'filter.wp_site_id' => ['sometimes', 'uuid'], 'filter.visitor_hash' => ['sometimes', 'string', 'regex:/^[0-9a-f]{64}$/'],
            'filter.result' => ['sometimes', Rule::in(WhoisLookup::RESULTS)], 'filter.query_kind' => ['sometimes', Rule::in(WhoisLookup::KINDS)],
            'filter.from' => ['sometimes', 'date_format:Y-m-d'], 'filter.to' => ['sometimes', 'date_format:Y-m-d'], 'q' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);
        $query = WhoisLookup::query();
        foreach (['brand_id', 'wp_site_id', 'visitor_hash', 'result', 'query_kind'] as $column) {
            if (is_string($value = $request->input("filter.{$column}")) && $value !== '') {
                $query->where($column, $value);
            }
        }
        if ($from = $request->input('filter.from')) {
            $query->where('created_at', '>=', $from);
        }
        if ($to = $request->input('filter.to')) {
            $query->where('created_at', '<', \Carbon\CarbonImmutable::parse($to)->addDay()->toDateString());
        }
        if (($q = trim((string) $request->query('q', ''))) !== '') {
            $query->where('domain_name', 'ilike', '%'.addcslashes($q, '%_\\').'%');
        }

        return CursorPagination::respond($query, $request, ['created_at'], JsonResource::class);
    }
}
