<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Customers\Models\Customer;
use App\Modules\Domains\Models\Domain;
use App\Modules\Inventory\Models\Server;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Quote;
use App\Modules\Services\Models\Service;
use App\Modules\Support\Models\Ticket;
use App\Shared\Contracts\AccessControl;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/admin/search?q= (globalSearch, docs/07 patrón 16). Busca en los datos reales de la
 * organización. Cada tipo solo aparece si la persona puede ver ese tipo: el resto ni se consulta.
 */
final class GlobalSearchController extends Controller
{
    private const PER_TYPE = 5;

    public function __invoke(Request $request, AccessControl $access): JsonResponse
    {
        $user = $request->user();
        if ($access->mustChangePassword($user)) {
            throw new ProblemException(403, 'password_change_required');
        }
        if ($access->mustEnrollMfa($user)) {
            throw ProblemException::mfaRequired();
        }
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $q = trim($data['q']);
        $like = '%'.addcslashes($q, '%_\\').'%';
        $customer = fn (?Customer $c): ?string => $c === null ? null : ($c->trade_name ?: $c->legal_name);
        $byCustomer = fn (Builder $w) => $w->orWhereHas('customer', fn (Builder $c) => $c->where('legal_name', 'ilike', $like)->orWhere('trade_name', 'ilike', $like));

        /** @var array<string, array{0: string, 1: callable(): Builder, 2: callable(Model): array{0: string, 1: ?string}}> $types */
        $types = [
            'customer' => ['customers.customer.view', fn () => Customer::query()->where(fn (Builder $w) => $w->where('legal_name', 'ilike', $like)->orWhere('trade_name', 'ilike', $like)
                ->orWhere('code', 'ilike', $like)->orWhere('tax_id', 'ilike', $like)->orWhere('email', 'ilike', $like)->orWhere('phone', 'ilike', $like))->orderBy('legal_name'),
                fn ($r) => [$r->trade_name ?: $r->legal_name, implode(' · ', array_filter([$r->code, $r->tax_id]))]],
            'domain' => ['domains.domain.view', fn () => Domain::query()->with('customer:id,legal_name,trade_name')->where('name', 'ilike', $like)->orderBy('name'),
                fn ($r) => [$r->name, implode(' · ', array_filter([$customer($r->customer), $r->registry_expires_at === null ? null : 'vence '.$r->registry_expires_at->format('d/m/Y')]))]],
            'service' => ['services.service.view', fn () => Service::query()->with('customer:id,legal_name,trade_name')->where(fn (Builder $w) => $w->where('label', 'ilike', $like)->orWhere('code', 'ilike', $like))->orderBy('label'),
                fn ($r) => [$r->label, implode(' · ', array_filter([$r->code, $customer($r->customer)]))]],
            'invoice' => ['billing.invoice.view', fn () => Invoice::query()->with('customer:id,legal_name,trade_name')->whereNotNull('number')
                ->where(fn (Builder $w) => $byCustomer($w->whereRaw("(series || '-' || lpad(number::text, 8, '0')) ilike ?", [$like])->orWhereRaw("(series || '-' || number::text) ilike ?", [$like])))->orderByDesc('issued_at'),
                fn ($r) => [(string) $r->fullNumber(), $customer($r->customer)]],
            'ticket' => ['helpdesk.ticket.view', fn () => Ticket::query()->with('customer:id,legal_name,trade_name')->where(fn (Builder $w) => $byCustomer($w->where('number', 'ilike', $like)->orWhere('subject', 'ilike', $like)))->orderByDesc('created_at'),
                fn ($r) => [$r->number.' · '.$r->subject, $customer($r->customer)]],
            'lead' => ['sales.lead.view', fn () => Lead::query()->where(fn (Builder $w) => $w->where('name', 'ilike', $like)->orWhere('company_name', 'ilike', $like)->orWhere('email', 'ilike', $like)->orWhere('phone', 'ilike', $like)->orWhere('code', 'ilike', $like))->orderByDesc('created_at'),
                fn ($r) => [$r->company_name ?: $r->name, implode(' · ', array_filter([$r->code, $r->company_name ? $r->name : null]))]],
            'quote' => ['sales.quote.view', fn () => Quote::query()->where('number', 'ilike', $like)->orderByDesc('created_at'), fn ($r) => [$r->number, null]],
            'server' => ['inventory.server.view', fn () => Server::query()->where(fn (Builder $w) => $w->where('hostname', 'ilike', $like)->orWhereRaw('host(public_ip) ilike ?', [$like]))->orderBy('hostname'),
                fn ($r) => [$r->hostname, null]],
        ];

        $hits = [];
        foreach ($types as $type => [$permission, $query, $present]) {
            if (! $access->allows($user, $permission)) {
                continue;
            }
            foreach ($query()->limit(self::PER_TYPE)->get() as $row) {
                [$title, $subtitle] = $present($row);
                $hits[] = ['type' => $type, 'id' => $row->getKey(), 'title' => $title, 'subtitle' => $subtitle ?? ''];
            }
        }

        return response()->json(['data' => $hits]);
    }
}
