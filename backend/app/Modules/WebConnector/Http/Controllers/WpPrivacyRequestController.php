<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Controllers;

use App\Modules\Support\Models\PrivacyRequest;
use App\Modules\Support\Services\PrivacyRequestRegistrar;
use App\Modules\WebConnector\Contracts\CaptchaVerifier;
use App\Modules\WebConnector\Http\Concerns\ThrottlesPublicVisitors;
use App\Modules\WebConnector\Models\WpSite;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Settings\SettingsReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/**
 * Solicitudes ARCO del titular (Ley 29733) presentadas desde el sitio comercial
 * (bloque del widget o reenvío del plugin), por el canal de la política de
 * privacidad. El token del sitio fija marca y organización en el servidor; el
 * titular es anónimo (sin cuenta).
 *
 * `store` registra la solicitud reutilizando PrivacyRequestRegistrar y devuelve
 * la constancia (código de seguimiento + plazo), sin reflejar datos personales.
 * `status` consulta el estado por el código, solo estado y fechas.
 */
final class WpPrivacyRequestController
{
    use ThrottlesPublicVisitors;

    public function __construct(
        private readonly PrivacyRequestRegistrar $registrar,
        private readonly SettingsReader $settings,
        private readonly CaptchaVerifier $captcha,
    ) {}

    public function store(Request $request): JsonResponse
    {
        /** @var WpSite $site */
        $site = $request->attributes->get('wp_site');
        $brand = $site->brand ?? throw ProblemException::notFound();

        $ip = $this->visitorIp($request);
        $ipHash = $this->visitorIpHash($ip);
        $max = max(1, $this->settings->int('web_connector.forms.submissions_per_ip_per_hour', 10));
        $this->assertVisitorWithinLimit('wcn-privacy', $site->organization_id, $ipHash, $max, 'Demasiados envíos desde esta conexión. Intenta de nuevo más tarde.');

        $data = $request->validate([
            'request_type' => ['required', Rule::in(['access', 'rectification', 'cancellation', 'opposition'])],
            'requester_name' => ['required', 'string', 'min:2', 'max:255'],
            'requester_email' => ['required', 'string', 'email:rfc', 'max:255'],
            'requester_document_type' => ['required', Rule::in(['dni', 'ce', 'passport', 'ruc'])],
            'requester_document_number' => ['required', 'string', 'max:40'],
            'detail' => ['required', 'string', 'min:1', 'max:5000'],
            'website' => ['nullable', 'string', 'max:200'],
            'captcha_token' => ['nullable', 'string', 'max:4000'],
        ], [], [
            'request_type' => 'tipo de solicitud', 'requester_name' => 'nombre', 'requester_email' => 'correo electrónico',
            'requester_document_type' => 'tipo de documento', 'requester_document_number' => 'número de documento', 'detail' => 'detalle',
        ]);

        // Campo trampa: un bot lo rellena, una persona no (está oculto). No se revela.
        if (trim((string) ($data['website'] ?? '')) !== '') {
            throw ProblemException::validation(['detail' => ['No pudimos procesar la solicitud. Vuelve a intentarlo.']]);
        }

        // Captcha: gancho sin proveedor mientras D-24 siga abierta (enabled() = false → no bloquea).
        if ($this->captcha->enabled() && ! $this->captcha->verify($data['captcha_token'] ?? null, $ip)) {
            throw ProblemException::validation(['captcha_token' => ['No pudimos verificar que no eres un robot.']]);
        }

        // Idempotencia opcional por cabecera: un reenvío con la misma clave no abre otra solicitud.
        $idempotency = trim((string) $request->header('Idempotency-Key', ''));
        if ($idempotency !== '' && ! preg_match('/^[A-Za-z0-9_.:-]{8,200}$/', $idempotency)) {
            throw ProblemException::validation(['Idempotency-Key' => ['Clave de idempotencia no válida.']]);
        }
        $cacheKey = $idempotency !== '' ? 'privacy-idem:'.$site->organization_id.':'.hash('sha256', $idempotency) : null;
        if ($cacheKey !== null && is_array($cached = Cache::get($cacheKey))) {
            return response()->json(['data' => $cached], 201);
        }

        $this->recordVisitorHit('wcn-privacy', $site->organization_id, $ipHash, 3600);

        $attributes = [
            'request_type' => $data['request_type'],
            'requester_name' => trim($data['requester_name']),
            'requester_email' => strtolower(trim($data['requester_email'])),
            'requester_document_type' => $data['requester_document_type'],
            'requester_document_number' => trim($data['requester_document_number']),
            'customer_id' => null,
            'detail' => trim($data['detail']),
            'channel' => 'web_form',
        ];

        $record = $this->registrar->register($brand, $attributes, (int) config('hub.privacy.arco_response_days', 15));

        // Constancia: solo lo que el titular necesita, sin reflejar sus datos personales.
        $payload = [
            'code' => $record->code,
            'status' => $record->status,
            'received_at' => $record->received_at,
            'due_at' => $record->due_at,
            'message' => 'Hemos recibido tu solicitud sobre tus datos personales. Tu código de seguimiento es '
                .$record->code.'. Verificaremos tu identidad y te responderemos dentro del plazo legal.',
        ];
        if ($cacheKey !== null) {
            Cache::put($cacheKey, $payload, now()->addDay());
        }

        return response()->json(['data' => $payload], 201);
    }

    /** Consulta pública del estado de una solicitud por el código (sin datos personales). */
    public function status(Request $request, string $code): JsonResponse
    {
        /** @var WpSite $site */
        $site = $request->attributes->get('wp_site');
        $record = PrivacyRequest::query()
            ->where('brand_id', $site->brand_id)
            ->where('code', strtoupper($code))
            ->first() ?? throw ProblemException::notFound();

        return response()->json(['data' => [
            'code' => $record->code,
            'status' => $record->status,
            'received_at' => $record->received_at,
            'due_at' => $record->due_at,
            'answered_at' => $record->answered_at,
        ]]);
    }
}
