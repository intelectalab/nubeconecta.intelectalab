@php
    $ga4Id = trim((string) config('hub.commercial.analytics.ga4_id', ''));
    $metaId = trim((string) config('hub.commercial.analytics.meta_pixel_id', ''));
    // Solo se permiten caracteres de un ID válido, para poder pasarlo con seguridad por data-*.
    $ga4Id = preg_match('/^[A-Za-z0-9-]+$/', $ga4Id) ? $ga4Id : '';
    $metaId = preg_match('/^[0-9]+$/', $metaId) ? $metaId : '';
@endphp

{{-- Banner de consentimiento de cookies. Solo se muestra si hay analítica configurada
     (HUB_GA4_ID / HUB_META_PIXEL_ID): sin seguimiento no se fija ninguna cookie y no hace
     falta consentimiento. La lógica (mostrar, recordar y cargar la analítica tras aceptar)
     vive en resources/js/landing.js, servido desde 'self', para cumplir la CSP
     (script-src 'self'): NO debe haber <script> inline aquí.
     NOTA: para que GA4/Meta carguen de verdad tras el consentimiento, además de fijar los
     IDs hay que permitir googletagmanager.com / connect.facebook.net en la CSP de nginx
     (infra/docker/nginx/production.conf: directivas script-src y connect-src). --}}
@if ($ga4Id !== '' || $metaId !== '')
<div id="cookie-consent" role="dialog" aria-live="polite" aria-labelledby="cookie-consent-title" hidden
     data-ga4="{{ $ga4Id }}" data-meta="{{ $metaId }}"
     class="fixed bottom-4 left-4 right-4 sm:right-auto sm:max-w-md z-50 rounded-xl border border-outline-variant bg-surface-container-lowest p-5 shadow-[0_8px_30px_rgba(11,26,58,0.18)] opacity-0 translate-y-2 transition-all duration-300 motion-reduce:transition-none motion-reduce:transform-none">
    <h2 id="cookie-consent-title" class="font-headline-md text-on-surface text-base font-semibold mb-1">Usamos cookies</h2>
    <p class="text-sm text-on-surface-variant mb-4">
        Usamos cookies de analítica para entender cómo se usa este sitio y mejorarlo. Solo se activan si las aceptas.
        Puedes cambiar de opinión cuando quieras. Más información en nuestra
        <a class="underline text-primary-container" href="{{ route('landing.privacidad') }}">política de privacidad</a>.
    </p>
    <div class="flex flex-wrap gap-3">
        <button type="button" data-cookie-choice="accepted" class="px-4 py-2 rounded-lg bg-primary-container text-on-primary text-sm font-semibold hover:opacity-90">Aceptar</button>
        <button type="button" data-cookie-choice="rejected" class="px-4 py-2 rounded-lg border border-outline text-on-surface text-sm font-semibold hover:bg-surface-container">Rechazar</button>
    </div>
</div>
@endif
