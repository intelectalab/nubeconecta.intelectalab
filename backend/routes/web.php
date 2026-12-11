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
});
