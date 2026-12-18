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
use App\Modules\Tenancy\Support\TenantDomainHostResolver;
use App\Modules\WebConnector\Http\Controllers\SiteRenderController;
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
    public function home(Request $request): View|\Illuminate\Http\RedirectResponse|Response
    {
        $host = strtolower($request->getHost());

        if (str_starts_with($host, 'panel.')) {
            return redirect('/admin/');
        }

        // W6: dominio propio verificado del inquilino → su panel o el portal de sus clientes
        // (su sitio comercial se sirve en el subdominio/dominio de marca, abajo). Gobernado por
        // el mismo interruptor de tenancy-por-host (base_domain configurado).
        if (config('hub.tenancy.base_domain')) {
            $custom = TenantDomainHostResolver::activeCustom($host);
            if ($custom?->kind === 'custom_panel') {
                return redirect('/admin/');
            }
            if ($custom?->kind === 'custom_portal') {
                return redirect('/portal/');
            }
        }

        // Tramo 4: si el host es de un inquilino con sitio PUBLICADO, se sirve su sitio
        // comercial en la raíz (el panel sigue en /admin/). Apagado hasta tener wildcard.
        if (config('hub.tenancy.serve_tenant_sites')) {
            $rendered = app(SiteRenderController::class)->renderForHost($host);
            if ($rendered !== null) {
                return $rendered;
            }
        }

        if ($this->isTenantHost($host)) {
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

    // --- Páginas legales --------------------------------------------------

    private function contactEmail(): string
    {
        return (string) (config('hub.commercial.contact_email') ?: 'soporte@nubeconecta.com');
    }

    /** @param list<array<string,mixed>> $blocks */
    private function legal(string $title, string $lead, array $blocks): View
    {
        return view('public.legal', ['pageTitle' => $title, 'lead' => $lead, 'blocks' => $blocks]);
    }

    /** Responsable legal (razón social, RUC, marca) desde la entidad emisora de la marca comercial. */
    private function legalProvider(): array
    {
        $this->useOperatorOrganization();
        $info = $this->providerInfo($this->commercialBrand());

        return [
            'name' => $info['legal_name'] ?? 'NubeConecta',
            'ruc' => $info['tax_id'],
            'brand' => $info['brand_name'],
        ];
    }

    public function privacidad(): View
    {
        $p = $this->legalProvider();
        $mail = $this->contactEmail();
        $responsable = $p['name'].($p['ruc'] ? ', RUC '.$p['ruc'] : '');

        return $this->legal(
            'Política de privacidad',
            'Esta política explica cómo tratamos tus datos personales conforme a la Ley N.° 29733 y su Reglamento (D.S. 016-2024-JUS). Última actualización: 17 de diciembre de 2026.',
            [
                ['heading' => 'Responsable del tratamiento', 'paragraphs' => [
                    $responsable.', titular de la marca '.$p['brand'].'. Para cualquier asunto sobre tus datos personales, escríbenos a '.$mail.'.',
                ]],
                ['heading' => 'Qué datos tratamos', 'items' => [
                    'Datos de registro y contacto: nombre, correo, teléfono, empresa y documento fiscal.',
                    'Datos de uso de la plataforma y de facturación de tu suscripción.',
                    'Datos de pago: los procesa nuestra pasarela de pagos; no almacenamos los datos de tu tarjeta.',
                ]],
                ['heading' => 'Para qué los usamos', 'paragraphs' => ['Tratamos tus datos para:'], 'items' => [
                    'prestar y administrar el servicio;',
                    'emitir comprobantes y gestionar el cobro;',
                    'brindar soporte y atender tus solicitudes;',
                    'enviarte comunicaciones sobre el servicio;',
                    'cumplir obligaciones legales, tributarias y contables.',
                ]],
                ['paragraphs' => ['La base legal es la ejecución del contrato de servicio y, cuando corresponda, tu consentimiento.']],
                ['heading' => 'Con quién los compartimos', 'paragraphs' => [
                    'Compartimos datos solo con proveedores que nos ayudan a operar, limitados a lo necesario y bajo obligación de confidencialidad: la pasarela de pagos, el servicio de envío de correo y el alojamiento en la nube. No vendemos tus datos personales.',
                ]],
                ['heading' => 'Cuánto tiempo los conservamos', 'paragraphs' => [
                    'Conservamos tus datos mientras tengas una cuenta y durante los plazos que exijan las normas tributarias y contables. Luego los eliminamos o anonimizamos.',
                ]],
                ['heading' => 'Tus derechos', 'paragraphs' => [
                    'Puedes ejercer tus derechos de acceso, rectificación, cancelación y oposición (ARCO), además de los de información y portabilidad que reconoce la ley. Para ello escríbenos a '.$mail.' indicando tu solicitud, nombres completos y tipo y número de documento; verificaremos tu identidad y te responderemos dentro del plazo legal. También puedes acudir a la Autoridad Nacional de Protección de Datos Personales.',
                ], 'links' => [['label' => 'Presentar mi solicitud de datos personales en línea', 'url' => route('landing.datos')]]],
                ['heading' => 'Seguridad', 'paragraphs' => [
                    'Aplicamos medidas técnicas y organizativas razonables para proteger tus datos, incluido el cifrado de credenciales y el acceso restringido por roles.',
                ]],
                ['heading' => 'Cambios', 'paragraphs' => [
                    'Podemos actualizar esta política. Publicaremos aquí la versión vigente y, si el cambio es relevante, te avisaremos.',
                ]],
            ],
        );
    }

    public function terminos(): View
    {
        $p = $this->legalProvider();
        $mail = $this->contactEmail();
        $responsable = $p['name'].($p['ruc'] ? ' (RUC '.$p['ruc'].')' : '');

        return $this->legal(
            'Términos y condiciones',
            'Estos términos regulan el uso de la plataforma '.$p['brand'].', un servicio de software por suscripción ofrecido por '.$responsable.'. Al crear una cuenta o usar el servicio, los aceptas. Última actualización: 17 de diciembre de 2026.',
            [
                ['heading' => 'Qué es '.$p['brand'], 'paragraphs' => [
                    $p['brand'].' es una plataforma en línea (software como servicio) para vender y administrar hosting, dominios y servicios con tu propia marca. La infraestructura (servidores, hosting y dominios) la provee de forma independiente el proveedor que elijas; '.$p['brand'].' es el software de gestión, no el proveedor de esa infraestructura.',
                ]],
                ['heading' => 'Tu cuenta', 'paragraphs' => [
                    'Debes brindar datos veraces y mantener la confidencialidad de tus credenciales. Eres responsable de la actividad que ocurra en tu cuenta.',
                ]],
                ['heading' => 'Prueba, planes y facturación', 'paragraphs' => [
                    'Ofrecemos una prueba de 14 días sin tarjeta. Al terminar, eliges un plan. Los precios se muestran en soles o dólares y los impuestos aplican según ley. La suscripción se renueva automáticamente por el periodo elegido (mensual o anual) salvo que la canceles antes; emitimos el comprobante electrónico correspondiente.',
                ]],
                ['heading' => 'Uso aceptable', 'paragraphs' => ['Al usar el servicio te comprometes a:'], 'items' => [
                    'no emplearlo para fines ilícitos ni para vulnerar derechos de terceros;',
                    'no intentar dañar, sobrecargar ni acceder indebidamente a la plataforma;',
                    'cumplir las leyes aplicables a tu actividad y a la de tus clientes.',
                ]],
                ['paragraphs' => ['Podemos suspender o cerrar cuentas por incumplimiento de estos términos o por falta de pago, con aviso previo cuando corresponda.']],
                ['heading' => 'Tus datos y contenidos', 'paragraphs' => [
                    'Los datos y contenidos que cargas en la plataforma son tuyos. Puedes exportarlos y, al terminar la relación, podrás recuperarlos durante un periodo razonable antes de su eliminación.',
                ]],
                ['heading' => 'Disponibilidad y responsabilidad', 'paragraphs' => [
                    'Hacemos esfuerzos razonables por mantener el servicio disponible, pero no garantizamos que sea ininterrumpido. En los límites que permita la ley, no respondemos por fallas de servicios de terceros (como tu proveedor de infraestructura) ni por daños indirectos.',
                ]],
                ['heading' => 'Propiedad intelectual', 'paragraphs' => [
                    'La plataforma, su software y sus marcas nos pertenecen. Mientras tu suscripción esté vigente, te otorgamos una licencia de uso limitada, no exclusiva e intransferible.',
                ]],
                ['heading' => 'Ley aplicable y reclamos', 'paragraphs' => [
                    'Estos términos se rigen por las leyes de la República del Perú. Ante cualquier reclamo puedes usar nuestro Libro de Reclamaciones o acudir al Indecopi. Para consultas, escríbenos a '.$mail.'.',
                ]],
                ['heading' => 'Cambios', 'paragraphs' => [
                    'Podemos modificar estos términos. Publicaremos aquí la versión vigente y te avisaremos los cambios relevantes.',
                ]],
            ],
        );
    }

    public function reembolsos(): View
    {
        $p = $this->legalProvider();
        $mail = $this->contactEmail();

        return $this->legal(
            'Reembolsos y cancelaciones',
            'Cómo funcionan las cancelaciones y los reembolsos de tu suscripción a '.$p['brand'].'. Última actualización: 17 de diciembre de 2026.',
            [
                ['heading' => 'Prueba gratuita', 'paragraphs' => [
                    'La prueba de 14 días no tiene costo. Si no continúas, no se te cobra nada.',
                ]],
                ['heading' => 'Cancelación', 'paragraphs' => [
                    'Puedes cancelar tu suscripción cuando quieras desde tu panel o escribiéndonos a '.$mail.'. La cancelación surte efecto al final del periodo ya pagado; conservas el acceso hasta esa fecha.',
                ]],
                ['heading' => 'Suscripción mensual', 'paragraphs' => [
                    'Al cancelar no se cobra el mes siguiente. El mes en curso no se reembolsa, por tratarse de un servicio ya prestado.',
                ]],
                ['heading' => 'Suscripción anual', 'paragraphs' => [
                    'Si cancelas dentro de los primeros 7 días del cobro anual y no has hecho un uso sustancial del servicio, puedes solicitar el reembolso de ese periodo. Pasado ese plazo, la cancelación aplica al final del año contratado.',
                ]],
                ['heading' => 'Cómo hacemos los reembolsos', 'paragraphs' => [
                    'Los reembolsos se realizan por el mismo medio de pago con que se hizo la compra, dentro de los plazos de la pasarela.',
                ]],
                ['heading' => 'Servicios de terceros', 'paragraphs' => [
                    'Los cargos de infraestructura contratada con proveedores externos se rigen por las políticas de reembolso de ese proveedor, no por esta.',
                ]],
                ['heading' => 'Tus derechos como consumidor', 'paragraphs' => [
                    'Esta política no limita los derechos que te reconoce el Código de Protección y Defensa del Consumidor (Ley N.° 29571).',
                ]],
            ],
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
