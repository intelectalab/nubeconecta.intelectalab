<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Mail\NotificationMail;
use App\Modules\Notifications\Models\NotificationDelivery;
use App\Modules\Notifications\Models\NotificationDeliveryEvent;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Database\QueryException;

final class NotificationService
{
    public function __construct(private readonly AuditLogger $audit, private readonly CurrentOrganization $organization) {}

    /**
     * Además de la plantilla y el destinatario acepta `html_variables` (fragmentos HTML que se sanean,
     * p. ej. la respuesta escrita en el editor) y `attachments` (list<{name, mime, content}>).
     */
    public function send(array $params): NotificationDelivery
    {
        $orgId = $this->organization->id();
        $recipient = trim((string) ($params['recipient_address'] ?? ''));
        $template = $this->resolveTemplate((string) $params['template_code'], $params['brand_id'] ?? null, (string) ($params['locale'] ?? 'es'));
        $dedupeKey = (string) ($params['dedupe_key'] ?? hash('sha256', implode('|', [(string) $params['event'], mb_strtolower($recipient), (string) ($params['entity_type'] ?? ''), (string) ($params['entity_id'] ?? '')])));
        $resendOfId = $params['resend_of_id'] ?? null;
        if ($resendOfId !== null) $dedupeKey .= ':resend:'.Str::uuid();

        $existing = NotificationDelivery::query()->where('dedupe_key', $dedupeKey)->first();
        if ($existing) return $existing;

        $variables = is_array($params['variables'] ?? null) ? $params['variables'] : [];
        $subject = $this->render((string) ($template->subject ?? ''), $variables, false);
        $body = $this->render($template->body, $variables, $template->content_format === 'html', (array) ($params['html_variables'] ?? []));
        $attachments = array_map(static fn (array $a): array => ['name' => $a['name'], 'mime' => $a['mime'], 'content' => base64_encode($a['content'])], array_values((array) ($params['attachments'] ?? [])));

        try {
            return DB::transaction(function () use ($params, $orgId, $template, $recipient, $dedupeKey, $resendOfId, $subject, $body, $attachments): NotificationDelivery {
            $existing = NotificationDelivery::query()->where('dedupe_key', $dedupeKey)->first();
            if ($existing) return $existing;

            $delivery = new NotificationDelivery;
            $delivery->forceFill([
                'organization_id' => $orgId,
                'dedupe_key' => $dedupeKey,
                'event' => $params['event'],
                'notification_template_id' => $template->id,
                'channel' => 'email',
                'customer_id' => $params['customer_id'] ?? null,
                'recipient_contact_id' => $params['recipient_contact_id'] ?? null,
                'recipient_user_id' => $params['recipient_user_id'] ?? null,
                'recipient_address' => $recipient,
                'entity_type' => $params['entity_type'] ?? null,
                'entity_id' => $params['entity_id'] ?? null,
                'subject' => $subject,
                'body_snapshot' => $body,
                'resend_of_id' => $resendOfId,
                'is_manual' => $resendOfId !== null || (bool) ($params['is_manual'] ?? false),
                'created_by' => auth()->id(),
            ])->save();
            $delivery = NotificationDelivery::query()->where('dedupe_key', $dedupeKey)->firstOrFail();
            $this->recordEvent($delivery, 'queued');
            [$fromAddress, $fromName] = $this->brandFrom($params['brand_id'] ?? null, $orgId);
            $theme = $this->brandPresentation($params['brand_id'] ?? null, $orgId);
            Mail::to($recipient)->queue(new NotificationMail($subject, $body, $template->content_format === 'html', $delivery->id, $orgId, $fromAddress, $fromName, $attachments, $theme));
            return $delivery;
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) !== '23505') throw $exception;
            return NotificationDelivery::query()->where('dedupe_key', $dedupeKey)->firstOrFail();
        }
    }

    public function recordEvent(NotificationDelivery $delivery, string $status, array $detail = []): NotificationDeliveryEvent
    {
        return (new NotificationDeliveryEvent)->forceFill([
            'organization_id' => $delivery->organization_id,
            'notification_delivery_id' => $delivery->id,
            'status' => $status,
            'detail' => $detail,
            'occurred_at' => now(),
            'created_by' => auth()->id(),
        ])->save() ? NotificationDeliveryEvent::query()->where('notification_delivery_id', $delivery->id)->latest('created_at')->firstOrFail() : throw new \RuntimeException('No se pudo registrar el evento de notificación.');
    }

    /**
     * Remitente del correo según la marca (marca blanca, D-46): `email_from` /
     * `email_from_name` de la marca del aviso, si pertenece a la organización que
     * envía. Sin marca o sin remitente configurado → [null, null] (remitente por
     * defecto del sistema).
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function brandFrom(?string $brandId, string $orgId): array
    {
        if ($brandId === null) {
            return [null, null];
        }
        $brand = DB::table('brands')->where('id', $brandId)->where('organization_id', $orgId)->first(['email_from', 'email_from_name']);
        if ($brand === null) {
            return [null, null];
        }
        $from = trim((string) ($brand->email_from ?? ''));
        $name = trim((string) ($brand->email_from_name ?? ''));

        return [$from !== '' ? $from : null, $name !== '' ? $name : null];
    }

    /**
     * Presentación de marca para la envoltura HTML del correo (nombre, colores y
     * correo de soporte), tomada de la marca del aviso. Los colores vienen de
     * `brands.theme` (paleta clara); sin marca o sin tema, se devuelve vacío y la
     * plantilla usa su paleta neutra por defecto.
     *
     * @return array{name?: string, primary?: string, on_primary?: string, accent?: string, muted?: string, support_email?: string}
     */
    private function brandPresentation(?string $brandId, string $orgId): array
    {
        if ($brandId === null) {
            return [];
        }
        $brand = DB::table('brands')->where('id', $brandId)->where('organization_id', $orgId)->first(['name', 'theme', 'support_email']);
        if ($brand === null) {
            return [];
        }
        $out = [];
        $name = trim((string) ($brand->name ?? ''));
        if ($name !== '') {
            $out['name'] = $name;
        }
        $support = trim((string) ($brand->support_email ?? ''));
        if ($support !== '') {
            $out['support_email'] = $support;
        }
        $theme = is_string($brand->theme ?? null) ? json_decode((string) $brand->theme, true) : (array) ($brand->theme ?? []);
        $light = $theme['tokens']['colors']['light'] ?? ($theme['tokens']['colors']['dark'] ?? []);
        foreach (['primary', 'on_primary', 'accent'] as $key) {
            $value = trim((string) ($light[$key] ?? ''));
            if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $value) === 1) {
                $out[$key] = $value;
            }
        }
        $textMuted = trim((string) ($light['text_muted'] ?? ''));
        if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $textMuted) === 1) {
            $out['muted'] = $textMuted;
        }

        return $out;
    }

    private function resolveTemplate(string $code, ?string $brandId, string $locale): NotificationTemplate
    {
        $templates = NotificationTemplate::query()->where('code', $code)->where('channel', 'email')->where('is_active', true)->where(function ($query) use ($brandId): void {
            if ($brandId) $query->where('brand_id', $brandId)->orWhereNull('brand_id'); else $query->whereNull('brand_id');
        })->whereIn('locale', array_values(array_unique([$locale, 'es'])))->get();
        $template = $templates->sortBy(fn (NotificationTemplate $candidate): int => ($candidate->brand_id === $brandId && $candidate->locale === $locale ? 0 : ($candidate->brand_id === null && $candidate->locale === $locale ? 1 : ($candidate->brand_id === $brandId && $candidate->locale === 'es' ? 2 : 3))))->first();
        $template ??= $this->materializeDefault($code);
        return $template ?? throw ProblemException::validation(['template_code' => ["No existe una plantilla email activa para [{$code}]."]]);
    }

    /** Copia a la organización la plantilla de fábrica que aún no tiene (NotificationTemplateCatalog). */
    private function materializeDefault(string $code): ?NotificationTemplate
    {
        $default = NotificationTemplateCatalog::find($code);
        if ($default === null || NotificationTemplate::query()->where('code', $code)->where('channel', 'email')->exists()) {
            return null;
        }
        [, $subject, $body, $variables, $category] = $default;
        DB::table('notification_templates')->insertOrIgnore([
            'id' => (string) Str::uuid(), 'organization_id' => $this->organization->id(), 'code' => $code, 'channel' => 'email', 'brand_id' => null,
            'locale' => 'es', 'subject' => $subject, 'body' => $body, 'variables' => json_encode($variables, JSON_THROW_ON_ERROR),
            'is_active' => true, 'category' => $category, 'content_format' => 'html', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return NotificationTemplate::query()->where('code', $code)->where('channel', 'email')->whereNull('brand_id')->where('locale', 'es')->first();
    }

    /** @param array<string, string> $htmlVariables fragmentos que no se escapan; los limpia sanitizeHtml */
    private function render(string $text, array $variables, bool $html, array $htmlVariables = []): string
    {
        $rendered = preg_replace_callback('/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/', static function (array $match) use ($variables, $html, $htmlVariables): string {
            if (isset($htmlVariables[$match[1]])) return $html ? (string) $htmlVariables[$match[1]] : strip_tags((string) $htmlVariables[$match[1]]);
            $value = data_get($variables, $match[1], '');
            if (! is_scalar($value) && $value !== null) return '';
            $value = (string) ($value ?? '');
            return $html ? e($value, false) : $value;
        }, $text) ?? $text;
        return $html ? $this->sanitizeHtml($rendered) : strip_tags($rendered);
    }

    private function sanitizeHtml(string $html): string
    {
        $html = preg_replace('~<(script|style|iframe|object|embed)\b[^>]*>.*?</\1\s*>~is', '', $html) ?? $html;
        $allowedTags = (array) config('editor.html.allowed_tags', ['p', 'br', 'strong', 'em', 'ul', 'ol', 'li', 'a', 'h1', 'h2', 'h3']);
        $tags = '<'.implode('><', array_intersect($allowedTags, ['p','br','strong','em','ul','ol','li','a','h1','h2','h3'])).'>';
        $html = strip_tags($html, $tags);
        return preg_replace_callback('/<a\b([^>]*)>/i', static function (array $match): string {
            if (preg_match('/\bhref\s*=\s*(["\'])(.*?)\1/i', $match[1], $href) !== 1) return '<a>';
            $url = trim(html_entity_decode($href[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (preg_match('/^(https?:|mailto:)/i', $url) !== 1) return '<a>';
            return '<a href="'.e($url, false).'" rel="noopener noreferrer">';
        }, $html) ?? $html;
    }
}
