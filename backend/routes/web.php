<?php

use App\Http\Controllers\Landing\LandingController;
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
    Route::get('/politica-de-privacidad', 'privacidad')->name('privacidad');
    Route::get('/terminos-y-condiciones', 'terminos')->name('terminos');
    Route::get('/reembolsos-y-cancelaciones', 'reembolsos')->name('reembolsos');
    Route::get('/sitemap.xml', 'sitemap')->name('sitemap');
    Route::get('/robots.txt', 'robots')->name('robots');
});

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
