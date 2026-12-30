<?php

use App\Http\Controllers\Landing\LandingController;
use App\Http\Controllers\Tienda\TiendaController;
use App\Modules\Identity\Http\Middleware\ResolveTenantFromHost;
use App\Modules\Tenancy\Support\TenantDomainHostResolver;
use App\Modules\WebConnector\Http\Controllers\SiteRenderController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
 * Web comercial de NubeConecta (Blade, server-rendered). Enruta por host:
 * en el dominio del panel (panel.*) la raíz redirige al SPA de administración;
 * en el dominio comercial (www / apex) se sirve la landing.
 */
Route::controller(LandingController::class)->name('landing.')->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/precios', 'pricing')->name('precios');
    Route::get('/videos', 'videos')->name('videos');
    Route::get('/blog', 'blog')->name('blog');
    Route::get('/blog/{slug}', 'blogArticulo')->name('blog.articulo');
    Route::get('/ayuda', 'ayuda')->name('ayuda');
    Route::get('/ayuda/{slug}', 'ayudaArticulo')->name('ayuda.articulo');
    Route::get('/registro', 'registro')->name('registro');
    Route::post('/registro', 'registroStore')->name('registro.store')->middleware('throttle:10,1');
    Route::get('/registro/subdominio', 'subdominioCheck')->name('registro.subdominio')->middleware('throttle:60,1');
    Route::get('/verificar', 'verificar')->name('verificar');
    Route::get('/libro-de-reclamaciones', 'libro')->name('libro');
    Route::post('/libro-de-reclamaciones', 'libroStore')->name('libro.store')->middleware('throttle:10,1');
    Route::get('/datos-personales', 'datosPersonales')->name('datos');
    Route::post('/datos-personales', 'datosPersonalesStore')->name('datos.store')->middleware('throttle:10,1');
    Route::get('/politica-de-privacidad', 'privacidad')->name('privacidad');
    Route::get('/terminos-y-condiciones', 'terminos')->name('terminos');
    Route::get('/reembolsos-y-cancelaciones', 'reembolsos')->name('reembolsos');
    Route::get('/sitemap.xml', 'sitemap')->name('sitemap');
    Route::get('/robots.txt', 'robots')->name('robots');
});

/*
 * Sitio comercial del inquilino renderizado con Blade (M-WCN fase 2). La vista previa
 * va tras una URL firmada (la firma es la credencial; se abre en el editor sin sesión);
 * `ver/{install}` sirve el sitio ya publicado (404 si aún no se publicó). El enrutado por
 * host del inquilino a su sitio publicado llega en una fase posterior (requiere wildcard).
 */
/*
 * Tienda servida por el Hub: superficie del carrito (prototipo del brief del carrito).
 * Vive en el host del inquilino; ResolveTenantFromHost fija la org por subdominio para
 * las páginas sin token. Las páginas con token toman la org del propio carrito.
 */
Route::controller(TiendaController::class)->prefix('tienda')->name('tienda.')
    ->middleware(ResolveTenantFromHost::class)->group(function () {
        Route::get('configurar', 'configurar')->name('configurar');
        Route::get('carrito', 'carrito')->name('carrito');
        Route::get('cuenta', 'cuenta')->name('cuenta');
        Route::get('pago', 'pago')->name('pago');
        Route::get('confirmacion', 'confirmacion')->name('confirmacion');
    });

Route::controller(SiteRenderController::class)->prefix('sitio')->name('sitio.')->group(function () {
    // `p` y `ciclo` eligen la página dentro de la misma vista previa: no forman parte de la firma.
    Route::get('preview/{install}', 'preview')->whereUuid('install')->middleware('signed:p,ciclo')->name('preview');
    Route::get('imagen/{image}', 'image')->whereUuid('image')->name('imagen');
    Route::get('ver/{install}/{page?}', 'show')->whereUuid('install')->where('page', '[a-z0-9/_.-]*')->name('publico');
});

/*
 * Validación de TLS bajo demanda para Caddy (multitenancy): Caddy pregunta aquí
 * antes de emitir un certificado para `<sub>.<base>`. Responde 204 solo si el
 * subdominio es un inquilino ACTIVO (misma regla que ResolveTenantFromHost), o si
 * es un host propio del sistema; cualquier otro responde 404 y Caddy no emite cert.
 * Público y sin estado (lo llama Caddy desde la red interna); no revela más que la
 * existencia del subdominio, que ya es pública por naturaleza.
 */
Route::get('/internal/tls-check', function (Request $request) {
    $base = strtolower(trim((string) config('hub.tenancy.base_domain', '')));
    $domain = strtolower(trim((string) $request->query('domain', '')));

    if ($base === '' || $domain === '') {
        return response()->noContent(404);
    }

    // Hosts propios del sistema: siempre permitidos (tienen su propio certificado).
    if (in_array($domain, [$base, 'www.'.$base, 'panel.'.$base], true)) {
        return response()->noContent(204);
    }

    // Dominio propio verificado de un inquilino activo (W6): Caddy emite su certificado ACME.
    if (TenantDomainHostResolver::activeCustom($domain) !== null) {
        return response()->noContent(204);
    }

    if (! str_ends_with($domain, '.'.$base)) {
        return response()->noContent(404);
    }

    $label = substr($domain, 0, -(strlen($base) + 1));
    if ($label === '' || str_contains($label, '.') || preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', $label) !== 1) {
        return response()->noContent(404);
    }

    $exists = DB::table('organizations')->where('subdomain', $label)
        ->whereNull('deleted_at')->where('status', 'active')->exists();

    return response()->noContent($exists ? 204 : 404);
})->middleware('throttle:120,1')->name('internal.tls-check');

/*
 * Redirecciones 301 de las URLs del WordPress anterior (con y sin barra final).
 * Las páginas legales y las que ya existen (precios, ayuda, blog, registro, videos) NO se redirigen.
 */
(function (): void {
    $external = fn () => rtrim((string) (config('hub.commercial.alojamientoplus_url') ?: 'https://alojamientoplus.com'), '/');
    $map = [];
    foreach (['hosting', 'dominios', 'correo', 'cloud', 'servidores-vps', 'web-y-tiendas', 'moodle-y-sistemas'] as $slug) {
        $map[$slug] = fn () => redirect()->away($external(), 301);
    }
    foreach (['comprar', 'cotizacion', 'gracias', 'promociones'] as $slug) {
        $map[$slug] = fn () => redirect()->route('landing.precios', [], 301);
    }
    $map['contacto'] = fn () => redirect()->route('landing.registro', [], 301);
    $map['soporte'] = fn () => redirect()->route('landing.ayuda', [], 301);
    $map['inicio'] = fn () => redirect('/', 301);
    $map['2026/10/28/hello-world'] = fn () => redirect()->route('landing.blog', [], 301);

    foreach ($map as $slug => $handler) {
        Route::get('/'.$slug, $handler);
        Route::get('/'.$slug.'/', $handler);
    }
})();
