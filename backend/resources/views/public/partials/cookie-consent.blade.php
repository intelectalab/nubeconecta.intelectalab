@php
    $ga4Id = trim((string) config('hub.commercial.analytics.ga4_id', ''));
    $metaId = trim((string) config('hub.commercial.analytics.meta_pixel_id', ''));
    // Solo se permiten caracteres de un ID válido, para poder incrustarlo con seguridad en JS.
    $ga4Id = preg_match('/^[A-Za-z0-9-]+$/', $ga4Id) ? $ga4Id : '';
    $metaId = preg_match('/^[0-9]+$/', $metaId) ? $metaId : '';
@endphp

<div id="cookie-consent" role="dialog" aria-live="polite" aria-labelledby="cookie-consent-title" hidden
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

<script>
(function () {
    var KEY = 'nc_cookie_consent';
    var box = document.getElementById('cookie-consent');
    function read() { try { return window.localStorage.getItem(KEY); } catch (e) { return null; } }
    function write(v) { try { window.localStorage.setItem(KEY, v); } catch (e) {} }
@if ($ga4Id !== '' || $metaId !== '')
    var loaded = false;
    function loadAnalytics() {
        if (loaded) { return; }
        loaded = true;
@if ($ga4Id !== '')
        window.dataLayer = window.dataLayer || [];
        window.gtag = function () { window.dataLayer.push(arguments); };
        window.gtag('js', new Date());
        window.gtag('config', @json($ga4Id), { anonymize_ip: true });
        var g = document.createElement('script');
        g.async = true;
        g.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(@json($ga4Id));
        document.head.appendChild(g);
@endif
@if ($metaId !== '')
        !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
        window.fbq('init', @json($metaId));
        window.fbq('track', 'PageView');
@endif
    }
@else
    function loadAnalytics() {}
@endif
    var stored = read();
    if (stored === 'accepted') { loadAnalytics(); return; }
    if (stored === 'rejected' || !box) { return; }
    box.hidden = false;
    // Dos cuadros para que la transición de aparición se aplique tras mostrar el banner.
    window.requestAnimationFrame(function () { box.classList.remove('opacity-0', 'translate-y-2'); });
    box.addEventListener('click', function (ev) {
        var btn = ev.target.closest ? ev.target.closest('[data-cookie-choice]') : null;
        if (!btn) { return; }
        var choice = btn.getAttribute('data-cookie-choice');
        write(choice);
        box.hidden = true;
        if (choice === 'accepted') { loadAnalytics(); }
    });
})();
</script>
