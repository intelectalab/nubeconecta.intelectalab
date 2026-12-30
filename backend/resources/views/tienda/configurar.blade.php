@extends('tienda.layout')

@section('title', 'Configurar ' . $product['name'])

@section('content')
    <div class="crumbs">
        <a href="{{ $storeUrl }}">Tienda</a><span class="sep">›</span>
        <span>Configurar</span>
    </div>

    <h1 class="page-title">Configurar {{ $product['name'] }} <span class="sku mono" style="font-size:14px;color:var(--muted)">{{ $product['code'] }}</span></h1>
    <p class="page-sub">Elige el ciclo de facturación, agrega un dominio si lo necesitas y selecciona complementos antes de continuar al carrito.</p>

    <div class="cols">
        <div>
            {{-- 1. Ciclo de facturación --}}
            <div class="card">
                <div class="section-head">
                    <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 9h18M8 3v4M16 3v4"/></svg></span>
                    <h2>1. Ciclo de facturación</h2>
                </div>
                <div class="card-body">
                    <div class="cycles">
                        @foreach($cycles as $c)
                            <div class="cyc {{ $c['id'] === $selectedCycleId ? 'on' : '' }}" data-cycle="{{ $c['id'] }}" data-net="{{ $c['net_minor'] }}" role="button" tabindex="0">
                                <div class="cyn">
                                    <span>{{ $c['label'] }}</span>
                                    @if($c['discount_pct'] > 0)<span class="dchip">−{{ $c['discount_pct'] }} %</span>@endif
                                </div>
                                <div class="cyp tnum">{{ $c['price'] }}</div>
                                <div class="cyr">Renueva {{ $c['renewal'] }}</div>
                            </div>
                        @endforeach
                    </div>
                    <p class="help">Tu cuenta se activa en un nodo con capacidad disponible tras el pago.</p>
                </div>
            </div>

            {{-- 2. Dominio (opcional) --}}
            <div class="card">
                <div class="section-head">
                    <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg></span>
                    <h2>2. Dominio</h2>
                    <span class="right">Opcional</span>
                </div>
                <div class="card-body">
                    <div class="tabs">
                        <button type="button" class="tab on" data-dom="register"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 5v14M5 12h14"/></svg> Registrar nuevo</button>
                        <button type="button" class="tab" data-dom="transfer"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M7 7h11l-3-3M17 17H6l3 3"/></svg> Transferir</button>
                        <button type="button" class="tab" data-dom="existing"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 7h16v12H4zM4 7l8 6 8-6"/></svg> Ya tengo uno</button>
                    </div>

                    <div class="grid2">
                        <div class="field full">
                            <label for="dom-name">Nombre de dominio</label>
                            <div class="domrow">
                                <span class="pre">www.</span>
                                <input type="text" id="dom-name" class="input" placeholder="miempresa.com.pe" autocomplete="off">
                            </div>
                            <p class="help" id="dom-hint">Escribe tu dominio con su extensión. Verificamos la disponibilidad al agregarlo al carrito.</p>
                        </div>
                        <div class="field" id="years-field">
                            <label for="dom-years">Periodo de registro</label>
                            <select id="dom-years" class="input">
                                <option value="1">1 año</option>
                                <option value="2">2 años</option>
                                <option value="3">3 años</option>
                                <option value="5">5 años</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 3. Complementos --}}
            @if(count($addons))
            <div class="card">
                <div class="section-head">
                    <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/></svg></span>
                    <h2>3. Complementos técnicos</h2>
                    <span class="right">Opcionales</span>
                </div>
                <div>
                    @foreach($addons as $a)
                        <label class="addon">
                            <input type="checkbox" class="addon-check" data-pid="{{ $a['product_id'] }}" data-plan="{{ $a['plan_id'] }}" data-net="{{ $a['net_minor'] }}">
                            <span class="am"><span class="n">{{ $a['name'] }}</span></span>
                            <span class="ap">+ {{ $a['price'] }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        {{-- Resumen / preview --}}
        <aside>
            <div class="card summary">
                <div class="card-body">
                    <h2>Resumen del pedido</h2>
                    <p class="scount">{{ $product['name'] }} · <span class="mono">{{ $product['code'] }}</span></p>
                    <div style="margin-top:10px">
                        <div class="srow"><span class="k" id="sum-plan-k">Plan</span><span class="v tnum" id="sum-plan">—</span></div>
                        <div id="sum-addons"></div>
                        <div class="srow"><span class="k">Dominio</span><span class="v" id="sum-domain" style="color:var(--muted);font-weight:500">Se calcula al agregar</span></div>
                        <div class="srow sdiv"><span class="k">Subtotal</span><span class="v tnum" id="sum-subtotal">—</span></div>
                        <div class="srow"><span class="k">IGV 18 %</span><span class="v tnum" id="sum-igv">—</span></div>
                    </div>
                    <div class="stotal sdiv">
                        <span class="k">Total del plan (incl. IGV)</span>
                        <span class="v" id="sum-total">—</span>
                    </div>
                    <p class="srenew" id="sum-note">El dominio y los complementos se confirman en el carrito.</p>
                    <div style="display:flex; flex-direction:column; gap:10px">
                        <button type="button" class="btn btn-primary btn-block" id="add-cart">Agregar al carrito</button>
                        <a class="btn btn-ghost btn-block" href="{{ $storeUrl }}">Volver al catálogo</a>
                    </div>
                    <p class="err" id="cfg-err" style="margin-top:12px"></p>
                </div>
            </div>
        </aside>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    var API = @json($apiBase);
    var BRAND = @json($brandCode);
    var CURRENCY = @json($currency);
    var PRODUCT = @json($product['id']);
    var CARRITO = @json($carritoUrl);

    var el = function (id) { return document.getElementById(id); };
    function money(minor) { return (CURRENCY === 'USD' ? 'US$ ' : 'S/ ') + (minor / 100).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ' '); }

    var selectedCycle = @json($selectedCycleId);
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

    // Agregar al carrito
    var add = el('add-cart');
    var err = el('cfg-err');
    function fail(msg) { err.textContent = msg || 'No pudimos agregar al carrito. Inténtalo de nuevo.'; err.classList.add('show'); add.disabled = false; add.textContent = 'Agregar al carrito'; }

    function post(path, body) {
        return window.hubFetch('POST', API + path, body)
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }

    add.addEventListener('click', function () {
        err.classList.remove('show');
        add.disabled = true;
        add.innerHTML = '<span class="spin"></span> Agregando…';

        var token = null, planItemId = null;
        post('/public/carts', { brand: BRAND, currency: CURRENCY }).then(function (res) {
            if (res.status !== 201) { throw { msg: (res.body && (res.body.detail || res.body.title)) || 'No se pudo iniciar el carrito.' }; }
            token = res.body.token || (res.body.data && res.body.data.token);
            return post('/public/carts/' + token + '/items', { product_id: PRODUCT, plan_id: selectedCycle, quantity: 1 });
        }).then(function (res) {
            if (res.status < 200 || res.status >= 300) { throw { msg: firstError(res.body) || 'No se pudo agregar el plan.' }; }
            var cart = res.body.data || res.body;
            (cart.items || []).forEach(function (it) { if (it.plan_id === selectedCycle && !it.parent_item_id) { planItemId = it.id; } });

            // Dominio (si se escribió)
            var dom = (el('dom-name').value || '').trim().toLowerCase().replace(/^www\./, '');
            var chain = Promise.resolve();
            if (dom && planItemId) {
                var body = { domain_name: dom, domain_action: domAction(), parent_item_id: planItemId };
                if (domAction() === 'register') { body.years = parseInt(el('dom-years').value, 10) || 1; }
                chain = chain.then(function () {
                    return post('/public/carts/' + token + '/items', body).then(function (r) {
                        if (r.status < 200 || r.status >= 300) { throw { msg: firstError(r.body) || 'No pudimos agregar ese dominio.' }; }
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
        }).catch(function (e) { fail(e && e.msg); });
    });

    function firstError(body) {
        if (!body) { return null; }
        if (body.errors) { for (var k in body.errors) { if (body.errors[k] && body.errors[k][0]) { return body.errors[k][0]; } } }
        return body.detail || body.title || body.message || null;
    }
})();
</script>
@endpush
