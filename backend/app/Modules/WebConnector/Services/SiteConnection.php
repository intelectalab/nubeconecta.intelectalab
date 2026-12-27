<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\Sales\Services\LeadService;
use App\Modules\Tenancy\Support\TenantDomainHostResolver;
use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Models\WebForm;
use App\Modules\WebConnector\Models\WebFormField;
use App\Modules\WebConnector\Models\WpSite;
use Illuminate\Support\Facades\DB;

/**
 * Conecta el sitio publicado con el sistema: dirección, clave publicable del widget y formulario de contacto.
 * Así la web de la empresa cobra, registra dominios y recibe mensajes con lo mismo que usa una web a medida (docs/15).
 */
final class SiteConnection
{
    public function __construct(private readonly WpSiteService $sites, private readonly LeadService $leads) {}

    /** Dirección principal: dominio propio verificado, subdominio de la plataforma o, sin ninguno, la dirección interna. */
    public function url(SiteTemplateInstall $install): string
    {
        $own = TenantDomainHostResolver::activeHostForOrganization((string) $install->organization_id, 'custom_site');
        if ($own !== null && config('hub.tenancy.serve_tenant_sites')) {
            return 'https://'.$own;
        }

        return $this->subdomain($install) ?? $this->internal($install);
    }

    public function internal(SiteTemplateInstall $install): string
    {
        return rtrim((string) config('app.url'), '/').route('sitio.publico', ['install' => $install->id], false);
    }

    private function subdomain(SiteTemplateInstall $install): ?string
    {
        $base = strtolower(trim((string) config('hub.tenancy.base_domain', '')));
        $label = $base === '' || ! config('hub.tenancy.serve_tenant_sites') ? null : DB::table('organizations')->where('id', $install->organization_id)->value('subdomain');

        return $label ? "https://{$label}.{$base}" : null;
    }

    /** Se llama al publicar. Sin HTTPS (desarrollo) el sitio se ve, pero no vende. */
    public function connect(SiteTemplateInstall $install): void
    {
        $url = $this->url($install);
        if (! str_starts_with($url, 'https://')) {
            return;
        }
        $site = $install->wp_site_id === null ? null : WpSite::query()->find($install->wp_site_id);
        // Otra web registrada con la misma dirección conserva la suya: esta usa la interna.
        if (WpSite::query()->withoutGlobalScope('organization')->whereRaw('lower(base_url) = ?', [strtolower($url)])->when($site, fn ($q) => $q->where('id', '<>', $site->id))->exists()) {
            $url = $this->internal($install);
        }
        $site ??= new WpSite(['brand_id' => $install->brand_id, 'kind' => 'embed']);
        $site->fill(['name' => 'Mi sitio · '.($install->brand?->name ?? 'web'), 'base_url' => $url, 'allowed_origins' => $this->origins($install)]);
        $site->forceFill(['status' => 'active', 'disabled_reason' => null])->save();

        $usable = $install->embed_key !== null && DB::table('wp_site_tokens')->where('wp_site_id', $site->id)->where('token_hash', hash('sha256', $install->embed_key))->whereNull('revoked_at')->exists();
        $install->forceFill(['wp_site_id' => $site->id] + ($usable ? [] : ['embed_key' => $this->sites->createToken($site, 'Clave de «Mi sitio»', 'embed', 0)['plain']]))->save();
        $this->contactForm($install);
    }

    /** @return list<string> */
    private function origins(SiteTemplateInstall $install): array
    {
        $hosts = array_filter([$this->url($install), $this->subdomain($install), $this->internal($install), $install->brand?->domain ? 'https://'.$install->brand->domain : null]);
        $origins = array_map(static fn (string $u): ?string => preg_match('#^https://[a-z0-9.-]+(:\d+)?#i', $u, $m) === 1 ? strtolower($m[0]) : null, $hosts);

        return array_values(array_unique(array_filter($origins)));
    }

    /** El mensaje de contacto llega como interesado al embudo de ventas. Si la empresa ya tiene uno propio, se respeta. */
    private function contactForm(SiteTemplateInstall $install): void
    {
        if (WebForm::query()->where('brand_id', $install->brand_id)->where('code', 'contacto')->exists()) {
            return;
        }
        $this->leads->ensureDefaults();
        $form = WebForm::query()->create(['brand_id' => $install->brand_id, 'code' => 'contacto', 'name' => 'Contacto', 'status' => 'active', 'destination' => 'lead',
            'lead_channel_id' => DB::table('lead_channels')->where('organization_id', $install->organization_id)->where('code', 'web')->value('id'), 'consent_required' => true, 'consent_purpose' => 'privacy',
            'consent_text' => ['es' => 'Acepto que usen mis datos para responder mi consulta.'], 'captcha_required' => false, 'success_message' => ['es' => 'Gracias. Recibimos su mensaje y le responderemos pronto.']]);
        foreach ([['name', 'Nombre', 'text'], ['email', 'Correo electrónico', 'email'], ['phone', 'Teléfono', 'phone'], ['message', 'Mensaje', 'textarea']] as $i => [$key, $label, $type]) {
            WebFormField::query()->create(['web_form_id' => $form->id, 'key' => $key, 'label' => ['es' => $label], 'field_type' => $type, 'is_required' => $key !== 'phone', 'maps_to' => $key, 'position' => $i]);
        }
    }
}
