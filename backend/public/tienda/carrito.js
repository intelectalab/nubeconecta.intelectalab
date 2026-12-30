// Tienda del Hub — paso 3 (Carrito). Datos en la isla #tienda-data.
(function () {
    var D = window.hubTiendaData();
    var API = D.apiBase;
    var TOKEN = D.token;

    function call(method, path, body) {
        return window.hubFetch(method, API + path, body);
    }

    function reload() { window.location.reload(); }

    // Eliminar línea
    document.querySelectorAll('[data-remove]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            btn.disabled = true;
            call('DELETE', '/public/carts/' + TOKEN + '/items/' + btn.getAttribute('data-remove'))
                .then(function (r) { if (r.ok) { reload(); } else { btn.disabled = false; } })
                .catch(function () { btn.disabled = false; });
        });
    });

    // Cantidad
    document.querySelectorAll('.qty').forEach(function (box) {
        var id = box.getAttribute('data-item');
        var input = box.querySelector('input');
        box.querySelectorAll('button').forEach(function (b) {
            b.addEventListener('click', function () {
                var q = Math.max(1, parseInt(input.value, 10) + parseInt(b.getAttribute('data-step'), 10));
                box.querySelectorAll('button').forEach(function (x) { x.disabled = true; });
                call('PATCH', '/public/carts/' + TOKEN + '/items/' + id, { quantity: q })
                    .then(function (r) { if (r.ok) { reload(); } else { box.querySelectorAll('button').forEach(function (x) { x.disabled = false; }); } })
                    .catch(function () { box.querySelectorAll('button').forEach(function (x) { x.disabled = false; }); });
            });
        });
    });

    // Cupón
    var apply = document.getElementById('coupon-apply');
    if (apply) {
        apply.addEventListener('click', function () {
            var code = (document.getElementById('coupon').value || '').trim();
            var err = document.getElementById('coupon-err');
            err.classList.remove('show');
            if (!code) { return; }
            apply.disabled = true;
            call('POST', '/public/carts/' + TOKEN + '/coupon', { code: code })
                .then(function (r) {
                    if (r.ok) { reload(); return; }
                    return r.json().then(function (j) {
                        err.textContent = (j && (j.detail || j.title)) || 'No pudimos aplicar ese código.';
                        err.classList.add('show');
                        apply.disabled = false;
                    });
                })
                .catch(function () { err.textContent = 'No pudimos aplicar ese código.'; err.classList.add('show'); apply.disabled = false; });
        });
    }
    var remove = document.getElementById('coupon-remove');
    if (remove) {
        remove.addEventListener('click', function () {
            remove.disabled = true;
            call('DELETE', '/public/carts/' + TOKEN + '/coupon').then(function (r) { if (r.ok) { reload(); } else { remove.disabled = false; } });
        });
    }

    // Comprobante: recordar preferencia para el paso Cuenta
    document.querySelectorAll('input[name=comprobante]').forEach(function (r) {
        r.addEventListener('change', function () { try { localStorage.setItem('hub_comprobante', r.value); } catch (e) {} });
    });
    try {
        var saved = localStorage.getItem('hub_comprobante');
        if (saved) { var el = document.querySelector('input[name=comprobante][value=' + saved + ']'); if (el) { el.checked = true; } }
    } catch (e) {}
})();
