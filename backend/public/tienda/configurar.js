// Tienda del Hub — paso 2 (Configurar). Datos en la isla #tienda-data.
(function () {
    var D = window.hubTiendaData();
    var API = D.apiBase;
    var BRAND = D.brandCode;
    var CURRENCY = D.currency;
    var PRODUCT = D.productId;
    var CARRITO = D.carritoUrl;
    var PRE = D.preselect || {};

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

    // --- Estado del configurador VPS ---
    function num(a) { return parseInt(a, 10) || 0; }
    function diskDelta() { var b = document.querySelector('.diskb.on'); return b ? num(b.getAttribute('data-delta')) : 0; }
    function locDelta() { var b = document.querySelector('.locb.on'); return b ? num(b.getAttribute('data-delta')) : 0; }
    function resDelta() {
        var sum = 0;
        document.querySelectorAll('.resgrid').forEach(function (g) {
            var on = g.querySelector('.resb.on');
            if (on) { sum += num(on.getAttribute('data-delta')); }
        });
        return sum;
    }

    function recompute() {
        var plan = cycleNet();
        var extras = 0;
        var addonHtml = '';
        document.querySelectorAll('.addon-check:checked').forEach(function (c) {
            var net = num(c.getAttribute('data-net'));
            extras += net;
            var name = c.closest('.addon').querySelector('.n').textContent;
            addonHtml += '<div class="srow"><span class="k">' + name + '</span><span class="v tnum">' + money(net) + '</span></div>';
        });
        if (el('sum-addons')) { el('sum-addons').innerHTML = addonHtml; }

        // Extras y recursos del VPS → fila "Extras" del resumen.
        var vpsExtras = diskDelta() + locDelta() + resDelta();
        document.querySelectorAll('.extrab.on').forEach(function (b) { vpsExtras += num(b.getAttribute('data-delta')); });
        var extrasRow = el('sum-extras');
        if (extrasRow) {
            var list = [];
            document.querySelectorAll('.resb.on[data-code]').forEach(function (b) {
                if (b.getAttribute('data-code')) { list.push(b.querySelector('.blk-t').textContent); }
            });
            document.querySelectorAll('.extrab.on').forEach(function (b) { list.push(b.querySelector('.blk-t').textContent); });
            extrasRow.innerHTML = list.length
                ? '<div class="srow"><span class="k">Extras</span><span class="v" style="font-weight:600;text-align:right">' + list.join('<br>') + '</span></div>'
                : '';
        }

        if (el('sum-plan')) { el('sum-plan').textContent = money(plan); }
        var sub = plan + extras + vpsExtras;
        var igv = Math.round(sub * 0.18);
        if (el('sum-subtotal')) { el('sum-subtotal').textContent = money(sub); }
        if (el('sum-igv')) { el('sum-igv').textContent = money(igv); }
        if (el('sum-total')) { el('sum-total').textContent = money(sub + igv); }
        syncTierLinks();
    }

    // Al cambiar de tier conservamos SO/ubicación/disco (y el contexto de edición).
    function syncTierLinks() {
        var tiers = document.querySelectorAll('.tierb[data-base]');
        if (!tiers.length) { return; }
        var q = [];
        var os = document.querySelector('.osb.on'); if (os) { q.push('os=' + encodeURIComponent(os.getAttribute('data-os'))); }
        var loc = document.querySelector('.locb.on'); if (loc) { q.push('loc=' + encodeURIComponent(loc.getAttribute('data-loc'))); }
        var disk = document.querySelector('.diskb.on'); if (disk) { q.push('disk=' + encodeURIComponent(disk.getAttribute('data-disk'))); }
        if (D.editToken && D.editItemId) { q.push('c=' + encodeURIComponent(D.editToken)); q.push('edit=' + encodeURIComponent(D.editItemId)); }
        tiers.forEach(function (a) {
            var base = a.getAttribute('data-base');
            a.setAttribute('href', q.length ? base + '&' + q.join('&') : base);
        });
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
            if (el('years-field')) { el('years-field').style.display = reg ? '' : 'none'; }
            if (el('dom-hint')) {
                el('dom-hint').textContent = reg
                    ? 'Escribe tu dominio con su extensión. Verificamos la disponibilidad al agregarlo al carrito.'
                    : (t.getAttribute('data-dom') === 'transfer' ? 'Traslada tu dominio desde otro proveedor (necesitarás el código EPP luego).' : 'Usa un dominio que ya tienes; solo lo apuntamos a tu servicio.');
            }
        });
    });

    document.querySelectorAll('.addon-check').forEach(function (c) { c.addEventListener('change', recompute); });

    // --- Bloques VPS: selección tipo radio por grupo ---
    function bindRadio(selector, onPick) {
        document.querySelectorAll(selector).forEach(function (b) {
            var grp = b.parentNode;
            var pick = function () {
                grp.querySelectorAll(selector.replace(/^\./, '.')).forEach(function (x) {
                    if (x.parentNode === grp) { x.classList.remove('on'); }
                });
                b.classList.add('on');
                if (onPick) { onPick(b); }
                recompute();
            };
            b.addEventListener('click', pick);
            b.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(); } });
        });
    }

    // Sistema operativo
    bindRadio('.osb', function (b) { if (el('sum-os')) { el('sum-os').textContent = b.getAttribute('data-os'); } });
    // Ubicación
    bindRadio('.locb', function (b) { if (el('sum-loc')) { el('sum-loc').textContent = b.getAttribute('data-name'); } });
    // Tipo de disco
    bindRadio('.diskb', function (b) {
        var row = el('sum-disk-row');
        if (row && el('sum-disk')) { el('sum-disk').textContent = b.querySelector('.blk-t').textContent; row.style.display = ''; }
    });
    // Recursos (RAM/CPU): cada grupo .resgrid es un radio independiente
    document.querySelectorAll('.resgrid').forEach(function (grp) {
        grp.querySelectorAll('.resb').forEach(function (b) {
            var pick = function () {
                grp.querySelectorAll('.resb').forEach(function (x) { x.classList.remove('on'); });
                b.classList.add('on');
                recompute();
            };
            b.addEventListener('click', pick);
            b.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(); } });
        });
    });
    // Extras (toggle múltiple)
    document.querySelectorAll('.extrab').forEach(function (b) {
        var toggle = function () { b.classList.toggle('on'); recompute(); };
        b.addEventListener('click', toggle);
        b.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle(); } });
    });

    // Preselección (retroceso/editar y cambio de tier)
    if (PRE.os) { var ob = document.querySelector('.osb[data-os="' + (window.CSS && CSS.escape ? CSS.escape(PRE.os) : PRE.os) + '"]'); if (ob) { document.querySelectorAll('.osb').forEach(function (x) { x.classList.remove('on'); }); ob.classList.add('on'); } }
    if (PRE.loc) { var lb = document.querySelector('.locb[data-loc="' + PRE.loc + '"]'); if (lb) { document.querySelectorAll('.locb').forEach(function (x) { x.classList.remove('on'); }); lb.classList.add('on'); } }
    if (PRE.disk) { var db = document.querySelector('.diskb[data-disk="' + PRE.disk + '"]'); if (db) { document.querySelectorAll('.diskb').forEach(function (x) { x.classList.remove('on'); }); db.classList.add('on'); } }

    // Sincroniza el resumen con la selección inicial del VPS.
    if (D.isVps) {
        var os0 = document.querySelector('.osb.on'); if (os0 && el('sum-os')) { el('sum-os').textContent = os0.getAttribute('data-os'); }
        var lc0 = document.querySelector('.locb.on'); if (lc0 && el('sum-loc')) { el('sum-loc').textContent = lc0.getAttribute('data-name'); }
        var dk0 = document.querySelector('.diskb.on'); if (dk0 && el('sum-disk') && el('sum-disk-row')) { el('sum-disk').textContent = dk0.querySelector('.blk-t').textContent; el('sum-disk-row').style.display = ''; }
    }
    recompute();

    // --- Construye el config del plan VPS para el carrito ---
    function vpsConfig() {
        var cfg = {};
        var assisted = false;
        var os = document.querySelector('.osb.on'); if (os) { cfg.os = os.getAttribute('data-os'); }
        var loc = document.querySelector('.locb.on'); if (loc) { cfg.location = loc.getAttribute('data-name'); cfg.location_code = loc.getAttribute('data-loc'); }
        var disk = document.querySelector('.diskb.on'); if (disk) { cfg.disk_type = disk.getAttribute('data-disk'); }
        document.querySelectorAll('.resgrid').forEach(function (g) {
            var on = g.querySelector('.resb.on');
            if (on && on.getAttribute('data-code')) {
                cfg[g.getAttribute('data-res') + '_upgrade'] = on.getAttribute('data-code');
                if (on.getAttribute('data-assisted')) { assisted = true; }
            }
        });
        var xs = [];
        document.querySelectorAll('.extrab.on').forEach(function (b) {
            xs.push(b.getAttribute('data-extra'));
            if (b.getAttribute('data-assisted')) { assisted = true; }
        });
        if (xs.length) { cfg.extras = xs.join(','); }
        if (assisted) { cfg.assisted = '1'; }
        return cfg;
    }

    // Agregar al carrito (o guardar cambios si venimos a editar una línea)
    var add = el('add-cart');
    var err = el('cfg-err');
    var domErr = el('dom-err');
    var EDITING = !!(D.editToken && D.editItemId);
    var ADD_LABEL = EDITING ? 'Guardar cambios' : 'Agregar al carrito';
    if (EDITING) { add.textContent = ADD_LABEL; }
    function resetBtn() { add.disabled = false; add.textContent = ADD_LABEL; }
    function fail(msg) { err.textContent = msg || 'No pudimos agregar al carrito. Inténtalo de nuevo.'; err.classList.add('show'); resetBtn(); }
    function failDomain(msg) {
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

        // En edición reutilizamos el carrito actual: borramos la línea anterior (sus hijas
        // caen con ella) y volvemos a agregar la selección. Si no, iniciamos un carrito nuevo.
        var ensureCart;
        if (EDITING) {
            ensureCart = window.hubFetch('DELETE', API + '/public/carts/' + D.editToken + '/items/' + D.editItemId)
                .then(function () { token = D.editToken; }, function () { token = D.editToken; });
        } else {
            ensureCart = post('/public/carts', { brand: BRAND, currency: CURRENCY }).then(function (res) {
                if (res.status !== 201) { throw { msg: (res.body && (res.body.detail || res.body.title)) || 'No se pudo iniciar el carrito.' }; }
                token = res.body.token || (res.body.data && res.body.data.token);
            });
        }

        ensureCart.then(function () {
            var planBody = { product_id: PRODUCT, plan_id: selectedCycle, quantity: 1 };
            if (D.isVps) { planBody.config = vpsConfig(); }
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

            // Complementos técnicos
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
