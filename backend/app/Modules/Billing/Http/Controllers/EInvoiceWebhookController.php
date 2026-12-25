<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Connectors\OwnEInvoiceConnector;
use App\Modules\Billing\Jobs\RefreshEInvoice;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\Platform;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * POST /api/v1/webhooks/einvoice?account={id}. Solo el SaaS propio avisa por webhook.
 * Firma: `X-Einvoice-Signature: t=<unix>,v1=<hmac-sha256 de "t.cuerpo">` con la clave de esa
 * cuenta. El aviso no cambia nada por sí mismo: hace que el sistema consulte el estado real.
 */
final class EInvoiceWebhookController
{
    private const TOLERANCE_SECONDS = 300;

    public function __invoke(Request $request, VaultService $vault, CurrentOrganization $organization): JsonResponse
    {
        $accountId = (string) $request->query('account', '');
        $account = Str::isUuid($accountId) ? Platform::crossOrg(fn () => ProviderAccount::withoutGlobalScope('organization')
            ->whereKey($accountId)->where('connector', OwnEInvoiceConnector::NAME)->where('connector_enabled', true)->first()) : null;
        if ($account !== null) {
            $organization->set((string) $account->organization_id);
        }
        $secret = $account === null ? '' : (string) ($vault->connectorCredentials('provider_account', (string) $account->id)['webhook_secret'] ?? '');
        if (! self::validSignature($request, $secret)) {
            throw new ProblemException(401, 'invalid_signature', 'Firma del webhook inválida o vencida.');
        }

        $body = (array) $request->json()->all();
        $eventId = trim((string) ($body['event_id'] ?? ''));
        if ($eventId === '') {
            throw ProblemException::validation(['event_id' => ['Falta el identificador del evento.']]);
        }
        $new = DB::table('webhook_events')->insertOrIgnore([
            'id' => (string) Str::uuid(), 'organization_id' => $organization->id(), 'provider' => 'einvoice', 'external_event_id' => mb_substr($eventId, 0, 200),
            'event_type' => mb_substr((string) ($body['event'] ?? 'document.updated'), 0, 100), 'signature_valid' => true, 'payload' => json_encode($body, JSON_THROW_ON_ERROR),
        ]);
        if ($new === 0) {
            return response()->json(['status' => 'ok', 'duplicate' => true]);
        }

        // {RUC}-{tipo}-{serie}-{número}: serie y número son únicos por empresa emisora.
        if (preg_match('/^(\d{11})-(\d{2})-([A-Z0-9]{4})-(\d{1,8})$/', (string) ($body['document_id'] ?? ''), $m) === 1) {
            $invoiceId = Invoice::query()->where('series', $m[3])->where('number', (int) $m[4])->whereHas('legalEntity', fn ($q) => $q->where('tax_id', $m[1]))->value('id');
            if ($invoiceId !== null) {
                RefreshEInvoice::dispatch((string) $invoiceId, (string) $organization->id())->onQueue('billing');
            }
        }

        return response()->json(['status' => 'ok', 'duplicate' => false]);
    }

    private static function validSignature(Request $request, string $secret): bool
    {
        if ($secret === '' || preg_match('/^t=(\d{1,12}),v1=([0-9a-f]{64})$/', (string) $request->header('X-Einvoice-Signature', ''), $m) !== 1) {
            return false;
        }

        return abs(time() - (int) $m[1]) <= self::TOLERANCE_SECONDS && hash_equals(hash_hmac('sha256', $m[1].'.'.$request->getContent(), $secret), $m[2]);
    }
}
