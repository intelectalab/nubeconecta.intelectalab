@extends('tienda.layout')

@section('title', 'Carrito de compras')

@section('content')
    <div class="crumbs">
        <a href="{{ $storeUrl }}">Tienda</a><span class="sep">›</span>
        <span>Carrito</span>
    </div>

    <h1 class="page-title">Carrito de compras</h1>
    <p class="page-sub">Revisa los servicios configurados, aplica un código promocional si corresponde y verifica el cálculo de IGV 18 %.</p>

    @if($d['count'] === 0)
        <div class="state">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M4 5h2l1.6 10h9.8L20 8H7"/><circle cx="9" cy="19" r="1.4"/><circle cx="17" cy="19" r="1.4"/></svg>
            <h2>Tu carrito está vacío</h2>
            <p>Agrega un plan de hosting, un dominio o un servidor para continuar.</p>
            <a class="btn btn-primary" href="{{ $storeUrl }}">Ir al catálogo</a>
        </div>
    @else
    <div class="cols">
        {{-- Columna principal --}}
        <div>
            <div class="card">
                <div class="card-head">
                    <h2>Servicios en el pedido ({{ $d['count'] }})</h2>
                    <span class="hint">Importes sin IGV</span>
                </div>

                @foreach($d['rows'] as $row)
                    <div class="line">
                        <span class="lico">
                            @if($row['kind'] === 'domain')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg>
                            @else
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="7" rx="1.5"/><rect x="3" y="13" width="18" height="7" rx="1.5"/><path d="M7 7.5h.01M7 16.5h.01"/></svg>
                            @endif
                        </span>

                        <div class="lmain">
                            <div class="lname">
                                <span class="n">{{ $row['name'] }}</span>
                                @if($row['sku'])<span class="sku">{{ $row['sku'] }}</span>@endif
                            </div>

                            @foreach($row['meta'] as $m)
                                <div class="lmeta">{{ $m }}</div>
                            @endforeach

                            @if($row['included_badge'])
                                <div style="margin-top:8px"><span class="badge ok">Incluido el primer año</span></div>
                            @endif

                            @if(count($row['children']))
                                <div class="lbreak">
                                    @foreach($row['children'] as $c)
                                        <span>{{ $c['label'] }}: @if($c['is_free'])Incluido @else {{ $c['price'] }} @endif</span>
                                    @endforeach
                                </div>
                            @endif

                            @if($row['can_qty'])
                                <div class="qty" data-item="{{ $row['id'] }}">
                                    <button type="button" data-step="-1" aria-label="Disminuir">−</button>
                                    <input type="text" inputmode="numeric" value="{{ $row['quantity'] }}" readonly>
                                    <button type="button" data-step="1" aria-label="Aumentar">+</button>
                                </div>
                            @endif

                            <div class="lactions">
                                <button type="button" class="danger" data-remove="{{ $row['id'] }}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M4 7h16M9 7V5h6v2M7 7l1 13h8l1-13"/></svg>
                                    Eliminar
                                </button>
                            </div>
                        </div>

                        <div class="lprice">
                            <div class="amt tnum {{ $row['is_free'] ? 'free' : '' }}">{{ $row['price'] }}</div>
                            @if($row['cycle_label'])<div class="sub">{{ $row['cycle_label'] }}</div>@endif
                            @if($row['renewal_label'])<div class="sub">Renueva {{ $row['renewal_label'] }}/{{ $row['renewal_unit'] }}</div>@endif
                        </div>
                    </div>
                @endforeach

                <div class="card-foot">
                    <a href="{{ $storeUrl }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" width="15" height="15"><path d="m15 6-6 6 6 6"/></svg>
                        Seguir comprando en el catálogo
                    </a>
                    <span>Activación automática tras confirmación de pago</span>
                </div>
            </div>

            <div class="duo">
                {{-- Código promocional --}}
                <div class="card">
                    <div class="card-head"><h2>Código promocional</h2></div>
                    <div class="card-body">
                        <div style="display:flex; gap:10px">
                            <input type="text" id="coupon" class="input" placeholder="Ej. PYME10" value="{{ $coupon ?? '' }}" @if($coupon) readonly @endif>
                            @if($coupon)
                                <button type="button" class="btn btn-ghost" id="coupon-remove">Quitar</button>
                            @else
                                <button type="button" class="btn btn-primary" id="coupon-apply">Aplicar</button>
                            @endif
                        </div>
                        <p class="err" id="coupon-err"></p>
                        @if($coupon)
                            <p class="help"><span class="badge ok">Cupón {{ $coupon }} aplicado</span></p>
                        @else
                            <p class="help">Ingresa tu código y presiona Aplicar para ver el descuento.</p>
                        @endif
                    </div>
                </div>

                {{-- Comprobante --}}
                <div class="card">
                    <div class="card-head"><h2>Comprobante tributario (SUNAT)</h2></div>
                    <div class="card-body">
                        <label class="radio"><input type="radio" name="comprobante" value="ruc"><span class="rt">Factura electrónica (RUC 11 dígitos)</span></label>
                        <label class="radio"><input type="radio" name="comprobante" value="dni" checked><span class="rt">Boleta de venta electrónica (DNI / CE)</span></label>
                        <p class="help">Los datos fiscales se completan en el paso 4 (Cuenta).</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Resumen --}}
        <aside>
            <div class="card summary">
                <div class="card-body">
                    <h2>Resumen del pedido</h2>
                    <p class="scount">{{ $d['count'] }} {{ $d['count'] === 1 ? 'servicio' : 'servicios' }} en carrito · Moneda {{ $d['currency'] }}</p>

                    <div style="margin-top:10px">
                        <div class="srow"><span class="k">Subtotal de servicios</span><span class="v tnum">{{ $d['money']['subtotal'] }}</span></div>
                        @if($d['has_discount'])
                            <div class="srow"><span class="k">Descuento</span><span class="v tnum" style="color:var(--success)">− {{ $d['money']['discount'] }}</span></div>
                        @endif
                        <div class="srow sdiv"><span class="k">Base imponible</span><span class="v tnum">{{ $d['money']['base'] }}</span></div>
                        <div class="srow"><span class="k">IGV 18 %</span><span class="v tnum">{{ $d['money']['tax'] }}</span></div>
                    </div>

                    <div class="stotal sdiv">
                        <span class="k">Total a pagar (incl. IGV)</span>
                        <span class="v">{{ $d['money']['total'] }}</span>
                    </div>

                    <div style="margin-top:16px; display:flex; flex-direction:column; gap:10px">
                        <a class="btn btn-primary btn-block" href="{{ $accountUrl }}">Continuar a Cuenta</a>
                        <a class="btn btn-ghost btn-block" href="{{ $storeUrl }}">Seguir comprando</a>
                    </div>

                    <div class="snote">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/><path d="m9 12 2 2 4-4"/></svg>
                        Emisión automática de comprobante electrónico SUNAT y aprovisionamiento inmediato tras el pago.
                    </div>
                </div>
            </div>
        </aside>
    </div>
    @endif
@endsection

@push('scripts')
<script>
(function () {
    var API = @json($apiBase);
    var TOKEN = @json($cartToken);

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
</script>
@endpush
