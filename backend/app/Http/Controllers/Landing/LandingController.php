<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landing;

use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\LegalEntity;
use App\Modules\Identity\Models\Organization;
use App\Modules\Blog\Models\BlogPost;
use App\Modules\Settings\Services\SettingsResolver;
use App\Modules\Support\Services\ComplaintRegistrar;
use App\Modules\Support\Services\PrivacyRequestRegistrar;
use App\Modules\Support\Models\KbArticle;
use App\Modules\Support\Models\KbCategory;
use App\Modules\Support\Services\KbService;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantSignup;
use App\Modules\Tenancy\Services\TenantSignupService;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Web comercial de NubeConecta renderizada en el servidor (Blade).
 * F0: portada (hero) + layout/nav/footer. Las demás pantallas llegan por fases
 * (ver .claude/plan-landing-blade-2026-12-11.md). Datos dinámicos (precios desde
 * saas_plans, KB, Libro) se cablean en F1/F2.
 */
final class LandingController
{
    /**
     * El host del panel y los subdominios de inquilino no muestran la landing
     * comercial: van al panel de administración (su login resuelve la marca del
     * inquilino por host). La landing solo se sirve en el dominio comercial.
     */
    public function home(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        $host = strtolower($request->getHost());

        if (str_starts_with($host, 'panel.') || $this->isTenantHost($host)) {
            return redirect('/admin/');
        }

        return view('public.inicio', ['plans' => $this->activePlans()]);
    }

    /**
     * ¿El host es el subdominio de un inquilino activo? (`<label>.<base>`, con
     * `label` válido y distinto de www/panel). Misma regla que ResolveTenantFromHost
     * y /internal/tls-check. Desactivado si no hay dominio base configurado.
     */
    private function isTenantHost(string $host): bool
    {
        $base = strtolower(trim((string) config('hub.tenancy.base_domain', '')));
        if ($base === '' || $host === $base || ! str_ends_with($host, '.'.$base)) {
            return false;
        }

        $label = substr($host, 0, -(strlen($base) + 1));
        if ($label === '' || in_array($label, ['www', 'panel'], true) || str_contains($label, '.')
            || preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', $label) !== 1) {
            return false;
        }

        return Organization::query()->where('subdomain', $label)
            ->whereNull('deleted_at')->where('status', 'active')->exists();
    }

    public function pricing(): View
    {
        return view('public.precios', ['plans' => $this->activePlans()]);
    }

    /** Planes SaaS activos para la sección de precios; vacío → la vista usa el diseño estático. */
    private function activePlans(): Collection
    {
        return SaasPlan::query()
            ->where('status', 'active')
            ->orderBy('price_minor')
            ->get();
    }

    public function videos(): View
    {
        return $this->soon('Videos');
    }

    // --- Blog ---------------------------------------------------------------

    public function blog(Request $request): View
    {
        $this->useOperatorOrganization();
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $query = $this->publishedPosts();
        if ($q !== '') {
            $query->where(fn (Builder $w) => $w->where('title', 'ilike', "%{$q}%")->orWhere('excerpt', 'ilike', "%{$q}%")->orWhere('body', 'ilike', "%{$q}%"));
        }
        $posts = $query->orderByDesc('published_at')->paginate(9)->withQueryString();

        return view('public.blog', ['posts' => $posts, 'q' => $q]);
    }

    public function blogArticulo(string $slug): View
    {
        $this->useOperatorOrganization();
        $post = $this->publishedPosts()->where('slug', $slug)->first();
        abort_if($post === null, 404);

        $related = $this->publishedPosts()
            ->where('id', '!=', $post->id)
            ->orderByDesc('published_at')->limit(3)
            ->get(['id', 'title', 'slug', 'excerpt', 'cover_image_url', 'published_at']);

        return view('public.blog-articulo', [
            'post' => $post,
            'body' => $this->sanitizeHtml((string) $post->body),
            'related' => $related,
        ]);
    }

    /** Entradas publicadas (ya vencida su fecha), comunes o de la marca NubeConecta. */
    private function publishedPosts(): Builder
    {
        return BlogPost::query()
            ->where('status', 'published')
            ->where('published_at', '<=', now())
            ->where(fn (Builder $w) => $w->whereNull('brand_id')->orWhereIn('brand_id', \App\Modules\Brands\Models\Brand::query()->whereRaw('lower(code) = ?', ['nubeconecta'])->select('id')));
    }

    // --- Centro de ayuda (KB público) ---------------------------------------

    public function ayuda(Request $request): View
    {
        $this->useOperatorOrganization();
        $q = trim((string) $request->query('q', ''));
        $q = mb_substr($q, 0, 100);

        $query = $this->publicArticles()->with('category:id,name,slug,sort_order');
        KbService::applySearch($query, $q);
        $articles = $query->orderBy('title')->get();

        // Agrupa por categoría pública (las categorías internas no se muestran).
        $groups = $articles
            ->filter(fn (KbArticle $a) => $a->category !== null)
            ->groupBy('kb_category_id')
            ->map(fn (Collection $items) => ['category' => $items->first()->category, 'articles' => $items])
            ->sortBy(fn (array $g) => [$g['category']->sort_order, $g['category']->name])
            ->values();

        return view('public.ayuda', ['groups' => $groups, 'q' => $q, 'total' => $groups->sum(fn ($g) => $g['articles']->count())]);
    }

    public function ayudaArticulo(string $slug): View
    {
        $this->useOperatorOrganization();
        $article = $this->publicArticles()->with('category:id,name,slug')->where('slug', $slug)->first();
        abort_if($article === null, 404);

        $related = $this->publicArticles()
            ->where('kb_category_id', $article->kb_category_id)
            ->where('id', '!=', $article->id)
            ->orderBy('title')->limit(5)->get(['id', 'title', 'slug']);

        return view('public.ayuda-articulo', [
            'article' => $article,
            'body' => $this->sanitizeHtml((string) $article->body),
            'related' => $related,
        ]);
    }

    /** Artículos públicos y publicados, de categoría pública, comunes o de la marca NubeConecta. */
    private function publicArticles(): Builder
    {
        return KbArticle::query()
            ->where('visibility', 'public')
            ->where('status', 'published')
            ->whereIn('kb_category_id', KbCategory::query()->where('visibility', 'public')->select('id'))
            ->where(fn (Builder $w) => $w->whereNull('brand_id')->orWhereIn('brand_id', \App\Modules\Brands\Models\Brand::query()->whereRaw('lower(code) = ?', ['nubeconecta'])->select('id')));
    }

    /** Cuerpo del artículo (HTML): solo etiquetas de texto, sin atributos salvo href seguro en enlaces. */
    private function sanitizeHtml(string $html): string
    {
        $html = strip_tags($html, '<p><br><ul><ol><li><strong><b><em><i><h2><h3><h4><a><blockquote><code><pre>');
        $html = preg_replace('/<(?!a\b)(\/?)([a-z0-9]+)\s[^>]*>/i', '<$1$2>', $html) ?? '';

        return preg_replace_callback('/<a\s[^>]*>/i', function (array $m): string {
            if (preg_match('/href\s*=\s*"((?:https?:\/\/|mailto:|\/)[^"]*)"/i', $m[0], $h) === 1) {
                return '<a href="'.e(html_entity_decode($h[1])).'" rel="noopener noreferrer">';
            }

            return '<a>';
        }, $html) ?? '';
    }

    // --- Registro de inquilinos (alta SaaS) ---------------------------------

    public function registro(Request $request): View
    {
        $this->useOperatorOrganization();
        $plans = $this->publicPlans();
        $selected = $plans->firstWhere('code', (string) $request->query('plan', ''))?->id;

        return view('public.registro', ['plans' => $plans, 'selectedPlan' => $selected]);
    }

    public function registroStore(Request $request, TenantSignupService $service): View|RedirectResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:160'],
            'contact_name' => ['required', 'string', 'max:160'],
            'contact_email' => ['required', 'email', 'max:190'],
            'contact_phone' => ['required', 'string', 'max:40'],
            'country' => ['required', 'string', 'size:2'],
            'customer_count_range' => ['required', Rule::in(TenantSignup::CUSTOMER_COUNT_RANGES)],
            'tax_id' => ['nullable', 'string', 'max:20'],
            'subdomain' => ['required', 'string', 'max:30', 'regex:'.TenantSignupService::SUBDOMAIN_RE],
            'saas_plan_id' => ['nullable', 'uuid'],
            'billing_cycle' => ['required', Rule::in(['monthly', 'annual'])],
            'accept_terms' => ['accepted'],
        ], [
            'subdomain.regex' => 'Usa de 3 a 30 letras minúsculas, números o guiones (sin empezar ni terminar con guion).',
            'accept_terms.accepted' => 'Debes aceptar los términos para crear tu cuenta.',
            'contact_email.email' => 'Escribe un correo válido.',
        ]);
        unset($data['accept_terms']);
        $data['source'] = 'website';

        $this->useOperatorOrganization();
        try {
            $signup = $service->register($data, (string) Str::uuid(), hash('sha256', (string) $request->ip()));
        } catch (ProblemException $e) {
            return back()->withInput()->withErrors($e->extra['errors'] ?? ['subdomain' => 'No pudimos crear tu cuenta con esos datos.']);
        }

        if ($signup->status === 'duplicate') {
            return back()->withInput()->withErrors(['subdomain' => 'Ese subdominio ya está en uso. Prueba con otro nombre o inicia sesión si ya tienes cuenta.']);
        }

        return view('public.registro-enviado', ['email' => $signup->contact_email]);
    }

    public function subdominioCheck(Request $request, TenantSignupService $service): JsonResponse
    {
        $this->useOperatorOrganization();

        return response()->json($service->subdomainAvailability((string) $request->query('valor', '')));
    }

    public function verificar(Request $request, TenantSignupService $service): View
    {
        $this->useOperatorOrganization();
        $panelUrl = config('hub.commercial.panel_url') ?: 'https://panel.nubeconecta.com/admin/';
        try {
            $signup = $service->verifyEmail((string) $request->query('token', ''));
        } catch (ProblemException $e) {
            $msg = $e->extra['errors']['token'][0] ?? 'No pudimos verificar tu correo.';

            return view('public.verificar', ['ok' => false, 'message' => $msg, 'panelUrl' => $panelUrl]);
        }

        return view('public.verificar', ['ok' => true, 'message' => null, 'panelUrl' => $panelUrl, 'subdomain' => $signup->subdomain]);
    }

    /** Planes visibles en el alta: públicos y activos (mismo criterio que la API pública). */
    private function publicPlans(): Collection
    {
        return SaasPlan::query()->where('status', 'active')->where('is_public', true)
            ->orderBy('sort_order')->orderBy('price_minor')->get();
    }

    /** La landing es la propia hub_app: fija la organización operadora para leer/escribir datos con scope. */
    private function useOperatorOrganization(): void
    {
        $id = Organization::query()->operators()->orderBy('created_at')->value('id');
        if ($id !== null) {
            app(CurrentOrganization::class)->set($id);
        }
    }

    // --- Páginas legales (copia provisional hasta la revisión legal) --------

    private function contactEmail(): string
    {
        return (string) (config('hub.commercial.contact_email') ?: 'soporte@nubeconecta.com');
    }

    /** @param list<array<string,mixed>> $blocks */
    private function legal(string $title, string $lead, array $blocks): View
    {
        return view('public.legal', ['pageTitle' => $title, 'lead' => $lead, 'blocks' => $blocks]);
    }

    public function privacidad(): View
    {
        $mail = $this->contactEmail();

        return $this->legal(
            'Política de privacidad',
            'Estamos finalizando la revisión legal de nuestra política de privacidad. El texto definitivo se publicará en esta página.',
            [[
                'heading' => 'Tus datos personales (Ley N.° 29733)',
                'paragraphs' => ["Puedes ejercer tus derechos de acceso, rectificación, cancelación u oposición (ARCO) sobre tus datos personales escribiéndonos a {$mail} e indicando tu solicitud, nombre completo, tipo y número de documento. Verificaremos tu identidad y te responderemos dentro del plazo legal."],
                'links' => [['label' => 'Presentar mi solicitud de datos personales en línea', 'url' => route('landing.datos')]],
            ]],
        );
    }

    public function terminos(): View
    {
        return $this->legal(
            'Términos y condiciones',
            'Estamos finalizando la revisión legal de nuestros términos. El texto definitivo se publicará en esta página.',
            [['paragraphs' => ["Para consultas sobre el servicio mientras tanto, escríbenos a {$this->contactEmail()}."]]],
        );
    }

    public function reembolsos(): View
    {
        return $this->legal(
            'Reembolsos y cancelaciones',
            'Estamos finalizando la revisión legal de nuestra política de reembolsos y cancelaciones. El texto definitivo se publicará en esta página.',
            [['paragraphs' => ["Para solicitudes de reembolso o cancelación, escríbenos a {$this->contactEmail()} con los datos de tu suscripción."]]],
        );
    }

    /** Formulario virtual del Libro de Reclamaciones de la marca comercial (Ley N.° 29571). */
    public function libro(): View
    {
        $this->useOperatorOrganization();
        $brand = $this->commercialBrand();

        return view('public.libro', [
            'provider' => $this->providerInfo($brand),
            'responseDays' => $brand !== null ? $this->complaintResponseDays($brand) : 15,
        ]);
    }

    /**
     * Registra la hoja (reclamo o queja) del consumidor anónimo del sitio comercial,
     * reutilizando ComplaintRegistrar (mismo núcleo que el panel, el portal y el plugin),
     * y muestra la constancia. La marca y la organización se fijan en el servidor.
     */
    public function libroStore(Request $request, ComplaintRegistrar $registrar): View|RedirectResponse
    {
        $this->useOperatorOrganization();
        $brand = $this->commercialBrand();
        if ($brand === null) {
            return back()->withInput()->withErrors(['detail' => 'No pudimos registrar tu solicitud en este momento. Escríbenos a '.$this->contactEmail().'.']);
        }

        $data = $request->validate([
            'complaint_type' => ['required', Rule::in(['claim', 'grievance'])],
            'consumer_name' => ['required', 'string', 'min:2', 'max:255'],
            'consumer_document_type' => ['required', Rule::in(['dni', 'ce', 'passport', 'ruc'])],
            'consumer_document_number' => ['required', 'string', 'max:40'],
            'consumer_address' => ['required', 'string', 'max:1000'],
            'consumer_email' => ['required', 'string', 'email:rfc', 'max:255'],
            'consumer_phone' => ['nullable', 'string', 'max:50'],
            'is_minor' => ['sometimes', 'boolean'],
            'guardian_name' => ['required_if:is_minor,1', 'nullable', 'string', 'max:255'],
            'service_description' => ['required', 'string', 'max:1000'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'currency' => ['required_with:amount', 'nullable', Rule::in(['PEN', 'USD'])],
            'detail' => ['required', 'string', 'min:1', 'max:5000'],
            'consumer_request' => ['required', 'string', 'min:1', 'max:5000'],
            'website' => ['nullable', 'string', 'max:200'],
        ], [
            'guardian_name.required_if' => 'Indica el nombre del apoderado si el consumidor es menor de edad.',
        ], [
            'complaint_type' => 'tipo', 'consumer_name' => 'nombre', 'consumer_document_type' => 'tipo de documento',
            'consumer_document_number' => 'número de documento', 'consumer_address' => 'dirección', 'consumer_email' => 'correo electrónico',
            'consumer_phone' => 'teléfono', 'guardian_name' => 'nombre del apoderado', 'service_description' => 'servicio contratado',
            'amount' => 'monto', 'detail' => 'detalle', 'consumer_request' => 'pedido',
        ]);

        // Campo trampa: un bot lo rellena; una persona no lo ve. No se revela el motivo real.
        if (trim((string) ($data['website'] ?? '')) !== '') {
            return back()->withInput()->withErrors(['detail' => 'No pudimos procesar la solicitud. Vuelve a intentarlo.']);
        }

        $amountMinor = isset($data['amount']) && $data['amount'] !== null && $data['amount'] !== ''
            ? (int) round(((float) $data['amount']) * 100) : null;

        $attributes = [
            'wp_site_id' => null,
            'complaint_type' => $data['complaint_type'],
            'consumer_name' => trim($data['consumer_name']),
            'consumer_document_type' => $data['consumer_document_type'],
            'consumer_document_number' => trim($data['consumer_document_number']),
            'consumer_address' => trim($data['consumer_address']),
            'consumer_email' => strtolower(trim($data['consumer_email'])),
            'consumer_phone' => $data['consumer_phone'] ?? null,
            'is_minor' => (bool) ($data['is_minor'] ?? false),
            'guardian_name' => $data['guardian_name'] ?? null,
            'customer_id' => null,
            'service_id' => null,
            'service_description' => trim($data['service_description']),
            'amount_minor' => $amountMinor,
            'currency' => $amountMinor !== null ? ($data['currency'] ?? null) : null,
            'detail' => trim($data['detail']),
            'consumer_request' => trim($data['consumer_request']),
            'ip_hash' => hash('sha256', (string) $request->ip()),
            'is_test' => false,
        ];

        $complaint = $registrar->register($brand, $attributes, $this->complaintResponseDays($brand));

        return view('public.libro-enviado', [
            'complaint' => $complaint,
            'provider' => $this->providerInfo($brand),
        ]);
    }

    /** Formulario público de solicitud de datos personales (ARCO, Ley N.° 29733). */
    public function datosPersonales(): View
    {
        $this->useOperatorOrganization();
        $brand = $this->commercialBrand();

        return view('public.datos-personales', [
            'provider' => $this->providerInfo($brand),
            'responseDays' => $this->arcoResponseDays(),
            'contactEmail' => $this->contactEmail(),
        ]);
    }

    /** Registra la solicitud ARCO del titular anónimo reutilizando PrivacyRequestRegistrar y muestra la constancia. */
    public function datosPersonalesStore(Request $request, PrivacyRequestRegistrar $registrar): View|RedirectResponse
    {
        $this->useOperatorOrganization();
        $brand = $this->commercialBrand();
        if ($brand === null) {
            return back()->withInput()->withErrors(['detail' => 'No pudimos registrar tu solicitud en este momento. Escríbenos a '.$this->contactEmail().'.']);
        }

        $data = $request->validate([
            'request_type' => ['required', Rule::in(['access', 'rectification', 'cancellation', 'opposition'])],
            'requester_name' => ['required', 'string', 'min:2', 'max:255'],
            'requester_email' => ['required', 'string', 'email:rfc', 'max:255'],
            'requester_document_type' => ['required', Rule::in(['dni', 'ce', 'passport', 'ruc'])],
            'requester_document_number' => ['required', 'string', 'max:40'],
            'detail' => ['required', 'string', 'min:1', 'max:5000'],
            'website' => ['nullable', 'string', 'max:200'],
        ], [], [
            'request_type' => 'tipo de solicitud', 'requester_name' => 'nombre', 'requester_email' => 'correo electrónico',
            'requester_document_type' => 'tipo de documento', 'requester_document_number' => 'número de documento', 'detail' => 'detalle',
        ]);

        // Campo trampa: un bot lo rellena; una persona no lo ve. No se revela el motivo real.
        if (trim((string) ($data['website'] ?? '')) !== '') {
            return back()->withInput()->withErrors(['detail' => 'No pudimos procesar la solicitud. Vuelve a intentarlo.']);
        }

        $record = $registrar->register($brand, [
            'request_type' => $data['request_type'],
            'requester_name' => trim($data['requester_name']),
            'requester_email' => strtolower(trim($data['requester_email'])),
            'requester_document_type' => $data['requester_document_type'],
            'requester_document_number' => trim($data['requester_document_number']),
            'customer_id' => null,
            'detail' => trim($data['detail']),
            'channel' => 'web_form',
        ], $this->arcoResponseDays());

        return view('public.datos-personales-enviado', [
            'record' => $record,
            'provider' => $this->providerInfo($brand),
            'contactEmail' => $this->contactEmail(),
        ]);
    }

    /** Plazo legal de respuesta ARCO: el mismo ajuste (hub.privacy.arco_response_days) que usa el plugin. */
    private function arcoResponseDays(): int
    {
        $days = (int) config('hub.privacy.arco_response_days', 15);

        return $days > 0 && $days <= 365 ? $days : 15;
    }

    /** La marca comercial del operador (prefiere el código conocido; si no, la primera activa). */
    private function commercialBrand(): ?Brand
    {
        return Brand::query()
            ->where('status', 'active')
            ->orderByRaw("case when lower(code) in ('nubeconecta', 'alojamientoplus', 'nc') then 0 else 1 end")
            ->orderBy('created_at')
            ->first();
    }

    /** Datos del proveedor para la constancia (razón social y RUC desde la entidad emisora de la marca). */
    private function providerInfo(?Brand $brand): array
    {
        $legal = $brand !== null && $brand->default_legal_entity_id !== null
            ? LegalEntity::query()->find($brand->default_legal_entity_id) : null;

        return [
            'brand_name' => $brand->name ?? 'NubeConecta',
            'legal_name' => $legal->legal_name ?? null,
            'tax_id' => $legal->tax_id ?? null,
        ];
    }

    /** Plazo de respuesta configurado para la marca; por defecto 15 días hábiles (Ley 31435). */
    private function complaintResponseDays(Brand $brand): int
    {
        $configured = app(SettingsResolver::class)->get('complaints.response_days', ['brand' => $brand->id]);

        return is_numeric($configured) && (int) $configured > 0 && (int) $configured <= 365 ? (int) $configured : 15;
    }

    // --- SEO ----------------------------------------------------------------

    public function sitemap(): Response
    {
        $this->useOperatorOrganization();
        $urls = [];
        $add = function (string $loc, $lastmod = null) use (&$urls): void {
            $urls[] = ['loc' => $loc, 'lastmod' => $lastmod?->toAtomString()];
        };

        $add(url('/'));
        $add(route('landing.precios'));
        $add(route('landing.ayuda'));
        foreach ($this->publicArticles()->orderBy('title')->get(['slug', 'updated_at', 'published_at']) as $a) {
            $add(route('landing.ayuda.articulo', $a->slug), $a->updated_at ?? $a->published_at);
        }
        $add(route('landing.blog'));
        foreach ($this->publishedPosts()->orderByDesc('published_at')->get(['slug', 'updated_at', 'published_at']) as $p) {
            $add(route('landing.blog.articulo', $p->slug), $p->updated_at ?? $p->published_at);
        }
        $add(route('landing.videos'));
        foreach (['privacidad', 'terminos', 'reembolsos', 'libro', 'datos'] as $name) {
            $add(route('landing.'.$name));
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $u) {
            $xml .= '  <url><loc>'.e($u['loc']).'</loc>'.($u['lastmod'] ? '<lastmod>'.$u['lastmod'].'</lastmod>' : '').'</url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $txt = "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /portal\nSitemap: ".url('/sitemap.xml')."\n";

        return response($txt, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function soon(string $title): View
    {
        return view('public.placeholder', ['pageTitle' => $title]);
    }
}
