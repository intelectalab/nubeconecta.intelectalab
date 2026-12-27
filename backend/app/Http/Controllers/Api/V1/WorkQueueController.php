<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Contracts\Models\Contract;
use App\Modules\Customers\Models\Customer;
use App\Modules\Domains\Models\Domain;
use App\Modules\Monitoring\Models\Alert;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Quote;
use App\Modules\Support\Models\Ticket;
use App\Modules\WebConnector\Models\WebFormSubmission;
use App\Modules\Work\Models\Task;
use App\Shared\Contracts\AccessControl;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * GET /api/v1/auth/me/work-queue: «Pendiente hoy» del escritorio de cada rol.
 *
 * Cada contador exige el permiso de ACTUAR, no solo el de ver: nadie recibe un pendiente que no
 * puede resolver (Ventas ve pagos, pero no los valida). Los datos de «Cómo voy» usan el de ver.
 */
final class WorkQueueController extends Controller
{
    public function __invoke(Request $request, AccessControl $access, CurrentOrganization $organization): JsonResponse
    {
        $user = $request->user();
        if ($access->mustChangePassword($user)) {
            throw new ProblemException(403, 'password_change_required');
        }
        if ($access->mustEnrollMfa($user)) {
            throw ProblemException::mfaRequired();
        }
        $can = fn (string ...$permissions): bool => array_filter($permissions, fn (string $p) => ! $access->allows($user, $p)) === [];
        $org = $organization->id();
        $now = now()->utc();
        $today = $now->toDateString();
        $in = fn (int $days): string => $now->copy()->addDays($days)->toDateString();
        $openTickets = fn () => Ticket::query()->whereNotIn('status', ['resolved', 'closed']);
        $openInvoices = fn () => Invoice::query()->where('balance_minor', '>', 0)->whereIn('status', ['issued', 'partially_paid', 'overdue']);
        $table = fn (string $name) => DB::table($name)->where('organization_id', $org);

        /** @var array<string, array{0: bool, 1: callable(): int}> $counters */
        $counters = [
            // Pendientes
            'web_submissions_new' => [$can('web_connector.form_submission.view', 'sales.lead.update'), fn () => WebFormSubmission::query()->where('status', 'received')->count()],
            'leads_followup_due' => [$can('sales.lead.update'), fn () => Lead::query()->where('status', 'open')->where('next_follow_up_at', '<=', $now->copy()->endOfDay())->count()],
            'quotes_expiring_7d' => [$can('sales.quote.update'), fn () => Quote::query()->where('status', 'sent')->whereBetween('valid_until', [$today, $in(7)])->count()],
            'payments_to_validate' => [$can('billing.payment.validate'), fn () => Payment::query()->where('status', 'reported')->count()],
            'invoices_overdue' => [$can('billing.dunning_event.view'), fn () => $openInvoices()->where('due_date', '<', $today)->count()],
            'einvoices_rejected' => [$can('billing.invoice.issue'), fn () => Invoice::query()->where('fiscal_status', 'rejected')->where('status', '<>', 'void')->count()],
            'einvoices_pending' => [$can('billing.invoice.issue'), fn () => Invoice::query()->where('fiscal_status', 'pending')->where('status', '<>', 'draft')->count()],
            'tickets_overdue' => [$can('helpdesk.ticket.update'), fn () => $openTickets()->where('resolution_due_at', '<', $now)->count()],
            'tickets_unassigned' => [$can('helpdesk.ticket.update'), fn () => $openTickets()->whereNull('assignee_id')->count()],
            'tickets_mine' => [$can('helpdesk.ticket.update'), fn () => $openTickets()->where('assignee_id', $user->getAuthIdentifier())->count()],
            'service_requests_pending' => [$can('services.service.delete') || $can('orders.provisioning_run.create'), fn () => $table('service_requests')->whereIn('status', array_keys(array_filter(['requested' => $can('services.service.delete'), 'needs_attention' => $can('orders.provisioning_run.create')])))->count()],
            'alerts_open' => [$can('monitoring.alert.update'), fn () => Alert::query()->where('status', 'open')->count()],
            'domains_expiring_7d' => [$can('domains.domain.update'), fn () => Domain::query()->where('status', 'active')->where('auto_renew', false)->whereBetween('registry_expires_at', [$today, $in(7)])->count()],
            'tasks_due' => [$can('work.task.view'), fn () => Task::query()->whereNotIn('status', ['done', 'cancelled'])->where('assignee_id', $user->getAuthIdentifier())->where('due_at', '<=', $now->copy()->endOfDay())->count()],
            'complaints_open' => [$can('complaints.complaint.update'), fn () => $table('complaints')->whereIn('status', ['received', 'in_progress'])->count()],
            'complaints_due_3d' => [$can('complaints.complaint.update'), fn () => $table('complaints')->whereIn('status', ['received', 'in_progress'])->where('due_at', '<=', $now->copy()->addDays(3))->count()],
            'privacy_requests_open' => [$can('complaints.privacy_request.update'), fn () => $table('privacy_requests')->whereIn('status', ['received', 'in_progress'])->count()],
            'contracts_unsigned' => [$can('contracts.contract.update'), fn () => Contract::query()->where('status', 'sent')->count()],
            'contracts_to_approve' => [$can('contracts.contract.approve'), fn () => Contract::query()->where('status', 'in_review')->count()],
            'contracts_ending_60d' => [$can('contracts.contract.update'), fn () => Contract::query()->where('status', 'signed_active')->whereBetween('ends_on', [$today, $in(60)])->count()],
            // Cómo voy
            'customers_active' => [$can('customers.customer.view'), fn () => Customer::query()->where('status', 'active')->count()],
            'leads_open' => [$can('sales.lead.view'), fn () => Lead::query()->where('status', 'open')->count()],
            'quotes_open' => [$can('sales.quote.view'), fn () => Quote::query()->where('status', 'sent')->count()],
            'quotes_accepted_month' => [$can('sales.quote.view'), fn () => Quote::query()->where('status', 'accepted')->where('updated_at', '>=', $now->copy()->startOfMonth())->count()],
            'tickets_open' => [$can('helpdesk.ticket.view'), fn () => $openTickets()->count()],
            'invoices_issued_month' => [$can('billing.invoice.view'), fn () => Invoice::query()->where('status', '<>', 'draft')->where('issue_date', '>=', $now->copy()->startOfMonth()->toDateString())->count()],
            'einvoices_accepted_month' => [$can('billing.invoice.view'), fn () => Invoice::query()->where('fiscal_status', 'accepted')->where('issue_date', '>=', $now->copy()->startOfMonth()->toDateString())->count()],
        ];

        $data = [];
        foreach ($counters as $key => [$allowed, $count]) {
            if ($allowed) {
                $data[$key] = $count();
            }
        }

        return response()->json(['data' => $data]);
    }
}
