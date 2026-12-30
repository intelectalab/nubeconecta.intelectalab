// Tienda del Hub — paso 6 (Confirmación). Datos en la isla #tienda-data.
(function () {
    var D = window.hubTiendaData();

    // Botón "Actualizar ahora" (reemplaza el onclick inline bloqueado por el CSP).
    var rl = document.getElementById('conf-reload');
    if (rl) { rl.addEventListener('click', function () { window.location.reload(); }); }

    // Sondeo solo mientras el pago se confirma.
    if (D.state !== 'pending') { return; }
    var API = D.apiBase;
    var TOKEN = D.token;
    var SID = D.sessionId;
    var tries = 0, max = 20;
    var timer = setInterval(function () {
        tries++;
        if (tries > max) { clearInterval(timer); return; }
        fetch(API + '/public/checkout-sessions/' + SID + '?cart_token=' + encodeURIComponent(TOKEN), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (j) {
                var st = j && (j.data ? j.data.status : j.status);
                if (st === 'paid' || st === 'completed' || st === 'manual_review' || st === 'cancelled' || st === 'expired') {
                    clearInterval(timer);
                    window.location.reload();
                }
            })
            .catch(function () {});
    }, 5000);
})();
