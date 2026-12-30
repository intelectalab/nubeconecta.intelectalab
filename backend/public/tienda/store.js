// Tienda del Hub — base compartida (cargada por el layout).
// Sin terceros (CLAUDE.md regla #5). CSP: script-src 'self' → este archivo se sirve
// desde el mismo origen; los datos por página llegan en una isla JSON (no ejecutable).
(function () {
    var m = document.querySelector('meta[name="csrf-token"]');
    // La tienda vive en el host del inquilino (dominio stateful de Sanctum): las mutaciones
    // del API público del carrito/checkout, al ser mismo-origen, requieren el token CSRF.
    window.HUB_CSRF = m ? m.getAttribute('content') : '';
    window.hubFetch = function (method, url, body) {
        var h = { 'Accept': 'application/json', 'X-CSRF-TOKEN': window.HUB_CSRF };
        if (body) { h['Content-Type'] = 'application/json'; }
        return fetch(url, { method: method, headers: h, body: body ? JSON.stringify(body) : undefined, credentials: 'same-origin' });
    };
    // Datos del servidor de cada página: isla <script type="application/json" id="tienda-data">.
    window.hubTiendaData = function () {
        var s = document.getElementById('tienda-data');
        if (!s) { return {}; }
        try { return JSON.parse(s.textContent || '{}'); } catch (e) { return {}; }
    };
})();
