@extends('tienda.layout')

@section('title', 'Pago')

@section('content')
    <div class="crumbs">
        <a href="{{ $storeUrl }}">Tienda</a><span class="sep">›</span>
        <a href="{{ $cartUrl }}">Carrito</a><span class="sep">›</span>
        <a href="{{ $accountUrl }}">Cuenta</a><span class="sep">›</span>
        <span>Pago</span>
    </div>

    <h1 class="page-title">Pago</h1>
    <p class="page-sub">Elige cómo pagar. El total quedó congelado al confirmar tu compra.</p>

    <div class="cols">
        <div>
            @if($inReview)
                {{-- Compra en revisión antes del cobro --}}
                <div class="card">
                    <div class="card-body" style="display:flex; gap:14px; align-items:flex-start">
                        <span class="sico" style="width:38px;height:38px;background:#FBF3E3;color:var(--warning)">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" width="20" height="20"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                        </span>
                        <div>
                            <h2 style="margin:0 0 6px; font-size:17px; font-weight:700">Tu compra está en revisión</h2>
                            <p style="margin:0; color:var(--secondary-text); font-size:14px; line-height:21px">
                                Antes de cobrar, algunas compras pasan por una revisión rápida (montos altos, varios dominios en un mismo pedido o datos poco habituales).
                                Te avisamos por correo el mismo día cuando quede habilitada para el pago. No se te ha cobrado nada.
                            </p>
                        </div>
                    </div>
                </div>
            @else
                {{-- Método de pago: tarjeta (pasarela segura) --}}
                <div class="payopt">
                    <div class="pohead">
                        <span class="poradio"></span>
                        <span class="poic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18"/></svg></span>
                        <span class="potitle">
                            <div class="t">Tarjeta de crédito o débito</div>
                            <div class="s">Visa, Mastercard, American Express y Diners</div>
                        </span>
                        <span class="potag">Sin recargo</span>
                    </div>
                    <div class="pobody">
                        <div class="securebox">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                            Los datos de tu tarjeta se escriben en la pasarela de pago segura, nunca en este sitio.
                        </div>
                        <p class="help" style="margin-top:12px">Al confirmar te llevamos a la pasarela y vuelves aquí con el resultado.</p>
                    </div>
                </div>

                {{-- Antes de cobrar --}}
                <div class="card" style="margin-top:18px">
                    <div class="card-body">
                        <div class="callout info">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="9"/><path d="M12 8h.01M11 12h1v4h1"/></svg>
                            <span><strong>Antes de cobrar</strong>Algunas compras pasan por una revisión antes del cobro: montos altos, varios dominios en un mismo pedido o datos poco habituales. Si es tu caso, te avisamos por correo el mismo día.</span>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- Resumen --}}
        <aside>
            <div class="card summary">
                <div class="card-body">
                    <h2>Resumen del pedido</h2>
                    <p class="scount">{{ $d['count'] }} {{ $d['count'] === 1 ? 'servicio' : 'servicios' }} · Moneda {{ $d['currency'] }}</p>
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
                        @if(! $inReview)
                            <button type="button" class="btn btn-primary btn-block" id="pay-btn">Confirmar y pagar {{ $d['money']['total'] }}</button>
                        @endif
                        <a class="btn btn-ghost btn-block" href="{{ $accountUrl }}">Volver a Cuenta</a>
                    </div>
                    <p class="err" id="pay-err" style="margin-top:12px"></p>
                    <div class="snote">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/><path d="m9 12 2 2 4-4"/></svg>
                        Emisión automática de factura o boleta electrónica SUNAT y activación del servicio al confirmarse el pago.
                    </div>
                </div>
            </div>
        </aside>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    var API = @json($apiBase);
    var TOKEN = @json($cartToken);
    var SID = @json($sessionId);
    var RETURN_URL = @json($confirmUrl);
    var CUENTA_URL = @json($accountUrl);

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
</script>
@endpush
