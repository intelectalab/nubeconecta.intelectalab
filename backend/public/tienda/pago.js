// Tienda del Hub — paso 5 (Pago). Datos en la isla #tienda-data.
(function () {
    var D = window.hubTiendaData();
    var API = D.apiBase;
    var TOKEN = D.token;
    var SID = D.sessionId;
    var RETURN_URL = D.confirmUrl;
    var CUENTA_URL = D.accountUrl;

    var btn = document.getElementById('pay-btn');
    if (!btn) { return; }
    var err = document.getElementById('pay-err');

    btn.addEventListener('click', function () {
        err.classList.remove('show');
        btn.disabled = true;
        var label = btn.textContent;
        btn.innerHTML = '<span class="spin"></span> Conectando con la pasarela…';

        window.hubFetch('POST', API + '/public/checkout-sessions/' + SID + '/pay', { cart_token: TOKEN, return_url: RETURN_URL }).then(function (r) {
            return r.json().then(function (j) { return { status: r.status, body: j }; });
        }).then(function (res) {
            var data = (res.body && res.body.data) || {};
            if (res.status >= 200 && res.status < 300 && data.redirect_url) {
                window.location.href = data.redirect_url;
                return;
            }
            btn.disabled = false; btn.textContent = label;
            if (res.status === 409 && res.body && res.body.type && String(res.body.type).indexOf('email') !== -1) {
                window.location.href = CUENTA_URL;
                return;
            }
            err.textContent = (res.body && (res.body.detail || res.body.title || res.body.message)) || 'No pudimos iniciar el pago. Inténtalo de nuevo.';
            err.classList.add('show');
        }).catch(function () {
            btn.disabled = false; btn.textContent = label;
            err.textContent = 'No pudimos conectar con la pasarela. Inténtalo de nuevo.';
            err.classList.add('show');
        });
    });
})();
