// Tienda del Hub — paso 2 (Configurar). Datos en la isla #tienda-data.
(function () {
    var D = window.hubTiendaData();
    var API = D.apiBase;
    var BRAND = D.brandCode;
    var CURRENCY = D.currency;
    var PRODUCT = D.productId;
    var CARRITO = D.carritoUrl;

    var el = function (id) { return document.getElementById(id); };
    function money(minor) { return (CURRENCY === 'USD' ? 'US$ ' : 'S/ ') + (minor / 100).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ' '); }

    var selectedCycle = D.selectedCycleId;
    function cycleNet() {
        var card = document.querySelector('.cyc[data-cycle="' + selectedCycle + '"]');
        return card ? parseInt(card.getAttribute('data-net'), 10) : 0;
    }
    function domAction() {
        var t = document.querySelector('.tab.on');
        return t ? t.getAttribute('data-dom') : 'register';
    }

    function recompute() {
        var plan = cycleNet();
        var addons = 0;
        var addonHtml = '';
        document.querySelectorAll('.addon-check:checked').forEach(function (c) {
            var net = parseInt(c.getAttribute('data-net'), 10);
            addons += net;
            var name = c.closest('.addon').querySelector('.n').textContent;
            addonHtml += '<div class="srow"><span class="k">' + name + '</span><span class="v tnum">' + money(net) + '</span></div>';
        });
        el('sum-addons').innerHTML = addonHtml;
        el('sum-plan').textContent = money(plan);
        var sub = plan + addons;
        var igv = Math.round(sub * 0.18);
        el('sum-subtotal').textContent = money(sub);
        el('sum-igv').textContent = money(igv);
        el('sum-total').textContent = money(sub + igv);
    }

    // Selección de ciclo
    document.querySelectorAll('.cyc').forEach(function (card) {
        var pick = function () {
            document.querySelectorAll('.cyc').forEach(function (x) { x.classList.remove('on'); });
            card.classList.add('on');
            selectedCycle = card.getAttribute('data-cycle');
            recompute();
        };
        card.addEventListener('click', pick);
        card.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(); } });
    });

    // Pestañas de dominio
    document.querySelectorAll('.tab[data-dom]').forEach(function (t) {
        t.addEventListener('click', function () {
            document.querySelectorAll('.tab[data-dom]').forEach(function (x) { x.classList.remove('on'); });
            t.classList.add('on');
            var reg = t.getAttribute('data-dom') === 'register';
            el('years-field').style.display = reg ? '' : 'none';
            el('dom-hint').textContent = reg
                ? 'Escribe tu dominio con su extensión. Verificamos la disponibilidad al agregarlo al carrito.'
                : (t.getAttribute('data-dom') === 'transfer' ? 'Traslada tu dominio desde otro proveedor (necesitarás el código EPP luego).' : 'Usa un dominio que ya tienes; solo lo apuntamos a tu servicio.');
        });
    });

    document.querySelectorAll('.addon-check').forEach(function (c) { c.addEventListener('change', recompute); });
    recompute();

    // VPS: refleja el sistema operativo elegido en el resumen.
    var osSelEl = el('vps-os');
    if (osSelEl) {
        var syncOs = function () { var o = el('sum-os'); if (o) { o.textContent = osSelEl.value || '—'; } };
        osSelEl.addEventListener('change', syncOs);
        syncOs();
    }

    // Agregar al carrito
    var add = el('add-cart');
    var err = el('cfg-err');
    var domErr = el('dom-err');
    function resetBtn() { add.disabled = false; add.textContent = 'Agregar al carrito'; }
    function fail(msg) { err.textContent = msg || 'No pudimos agregar al carrito. Inténtalo de nuevo.'; err.classList.add('show'); resetBtn(); }
    function failDomain(msg) {
        // El problema es el dominio: muéstralo JUNTO al campo (no en el resumen) y deja claro que es opcional.
        domErr.textContent = (msg || 'No pudimos agregar ese dominio.') + ' Prueba con otro, o deja el campo en blanco para continuar solo con el plan.';
        domErr.style.display = '';
        err.classList.remove('show');
        resetBtn();
        var input = el('dom-name');
        if (input) { try { input.focus(); input.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {} }
    }

    function post(path, body) {
        return window.hubFetch('POST', API + path, body)
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }

    add.addEventListener('click', function () {
        err.classList.remove('show');
        if (domErr) { domErr.style.display = 'none'; }
        add.disabled = true;
        add.innerHTML = '<span class="spin"></span> Agregando…';

        var token = null, planItemId = null;
        post('/public/carts', { brand: BRAND, currency: CURRENCY }).then(function (res) {
            if (res.status !== 201) { throw { msg: (res.body && (res.body.detail || res.body.title)) || 'No se pudo iniciar el carrito.' }; }
            token = res.body.token || (res.body.data && res.body.data.token);
            var planBody = { product_id: PRODUCT, plan_id: selectedCycle, quantity: 1 };
            if (D.isVps) {
                planBody.config = {};
                var osSel = el('vps-os');
                if (osSel && osSel.value) { planBody.config.os = osSel.value; }
                if (D.vpsLocation) { planBody.config.location = D.vpsLocation; }
            }
            return post('/public/carts/' + token + '/items', planBody);
        }).then(function (res) {
            if (res.status < 200 || res.status >= 300) { throw { msg: firstError(res.body) || 'No se pudo agregar el plan.' }; }
            var cart = res.body.data || res.body;
            (cart.items || []).forEach(function (it) { if (it.plan_id === selectedCycle && !it.parent_item_id) { planItemId = it.id; } });

            // Dominio (si se escribió; ausente en VPS)
            var domInput = el('dom-name');
            var dom = domInput ? (domInput.value || '').trim().toLowerCase().replace(/^www\./, '') : '';
            var chain = Promise.resolve();
            if (dom && planItemId) {
                var body = { domain_name: dom, domain_action: domAction(), parent_item_id: planItemId };
                if (domAction() === 'register') { body.years = parseInt(el('dom-years').value, 10) || 1; }
                chain = chain.then(function () {
                    return post('/public/carts/' + token + '/items', body).then(function (r) {
                        if (r.status < 200 || r.status >= 300) { throw { msg: firstError(r.body) || 'No pudimos agregar ese dominio.', field: 'dom' }; }
                    });
                });
            }

            // Complementos
            document.querySelectorAll('.addon-check:checked').forEach(function (c) {
                chain = chain.then(function () {
                    return post('/public/carts/' + token + '/items', { product_id: c.getAttribute('data-pid'), plan_id: c.getAttribute('data-plan'), parent_item_id: planItemId }).then(function () {});
                });
            });

            return chain.then(function () { return token; });
        }).then(function (tok) {
            try { document.cookie = 'hub_cart=' + tok + '; path=/; max-age=1209600; samesite=lax'; } catch (e) {}
            window.location.href = CARRITO + '?c=' + tok;
        }).catch(function (e) { if (e && e.field === 'dom') { failDomain(e.msg); } else { fail(e && e.msg); } });
    });

    function firstError(body) {
        if (!body) { return null; }
        if (body.errors) { for (var k in body.errors) { if (body.errors[k] && body.errors[k][0]) { return body.errors[k][0]; } } }
        return body.detail || body.title || body.message || null;
    }
})();
