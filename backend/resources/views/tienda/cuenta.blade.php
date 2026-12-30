@extends('tienda.layout')

@section('title', 'Su cuenta')

@section('content')
    <div class="crumbs">
        <a href="{{ $storeUrl }}">Tienda</a><span class="sep">›</span>
        <a href="{{ $cartUrl }}">Carrito</a><span class="sep">›</span>
        <span>Cuenta</span>
    </div>

    <h1 class="page-title">Su cuenta</h1>
    <p class="page-sub">Crea tu cuenta para confirmar la compra. Los datos de facturación se usan para emitir tu comprobante electrónico SUNAT.</p>

    <div class="cols">
        {{-- Columna principal --}}
        <div>
            <div class="seg">
                <button type="button" class="on">Crear una cuenta</button>
                <a class="btn btn-ghost" style="height:44px" href="{{ $brand['portal_url'] }}">Ya estoy registrado</a>
            </div>

            {{-- ============ FORMULARIO ============ --}}
            <div id="account-form">
                {{-- 1. Contacto --}}
                <div class="card">
                    <div class="section-head">
                        <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="8" r="4"/><path d="M4 20a8 8 0 0 1 16 0"/></svg></span>
                        <h2>1. Información de contacto</h2>
                    </div>
                    <div class="card-body">
                        <div class="grid2">
                            <div class="field full">
                                <label for="f-name">Nombre completo o razón social *</label>
                                <input type="text" id="f-name" class="input" autocomplete="name" placeholder="Ej. Carlos Mendoza / Comercial Andina S.A.C." maxlength="200">
                                <p class="err" data-err="name"></p>
                            </div>
                            <div class="field full">
                                <label for="f-email">Correo electrónico *</label>
                                <input type="email" id="f-email" class="input" autocomplete="email" placeholder="tucorreo@empresa.com" maxlength="200">
                                <p class="help">Te enviaremos un código para verificarlo antes de pagar.</p>
                                <p class="err" data-err="email"></p>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 2. Facturación --}}
                <div class="card">
                    <div class="section-head">
                        <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8M8 11h8M8 15h5"/></svg></span>
                        <h2>2. Datos de facturación</h2>
                        <span class="right">Comprobante: <strong id="comprobante-label" style="color:var(--ink)">Boleta de venta</strong></span>
                    </div>
                    <div class="card-body">
                        <div class="grid2">
                            <div class="field">
                                <label for="f-doctype">Tipo de documento *</label>
                                <select id="f-doctype" class="input">
                                    <option value="dni">DNI</option>
                                    <option value="ruc">RUC</option>
                                    <option value="ce">Carné de extranjería</option>
                                    <option value="passport">Pasaporte</option>
                                    <option value="foreign_tax_id">Tax ID (extranjero)</option>
                                </select>
                            </div>
                            <div class="field">
                                <label for="f-docnum">Número de documento *</label>
                                <input type="text" id="f-docnum" class="input" inputmode="numeric" placeholder="20604589123" maxlength="20">
                                <p class="help" id="doc-hint">DNI: 8 dígitos.</p>
                                <p class="err" data-err="doc_number"></p>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 3. Titular del dominio (solo si hay dominio en el carrito) --}}
                @if(count($d['domains']))
                <div class="card">
                    <div class="section-head">
                        <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg></span>
                        <h2>3. Titular del dominio</h2>
                        <span class="right"><span class="mono">{{ implode(', ', $d['domains']) }}</span></span>
                    </div>
                    <div class="card-body">
                        <div class="callout info">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="9"/><path d="M12 8h.01M11 12h1v4h1"/></svg>
                            <span>Por defecto, el titular del dominio es el mismo titular de la cuenta. Si la extensión pide datos adicionales, los completaremos contigo tras la compra.</span>
                        </div>
                    </div>
                </div>
                @endif

                {{-- Verificación y términos (nº según haya o no sección de dominio) --}}
                <div class="card">
                    <div class="section-head">
                        <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/></svg></span>
                        <h2>{{ count($d['domains']) ? '4' : '3' }}. Verificación y términos</h2>
                    </div>
                    <div class="card-body">
                        <div class="callout warn" style="margin-bottom:14px">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 9v4M12 17h.01M10.3 4l-7 12a2 2 0 0 0 1.7 3h14a2 2 0 0 0 1.7-3l-7-12a2 2 0 0 0-3.4 0z"/></svg>
                            <span><strong>El correo se verifica antes de pagar</strong>Te enviamos un código de 6 dígitos a tu correo. Mientras no lo confirmes, la compra no pasa al pago.</span>
                        </div>

                        <label class="check">
                            <input type="checkbox" id="f-terms">
                            <span>
                                <span class="ct">Acepto los
                                    @if($brand['terms_url'])<a href="{{ $brand['terms_url'] }}" target="_blank" rel="noopener">términos y condiciones</a>@else términos y condiciones @endif
                                    y la
                                    @if($brand['privacy_url'])<a href="{{ $brand['privacy_url'] }}" target="_blank" rel="noopener">política de privacidad</a>@else política de privacidad @endif.
                                </span>
                                <span class="cs">Queda registrada la versión que aceptas hoy.</span>
                            </span>
                        </label>
                        <p class="err" data-err="accept_terms"></p>

                        <p class="help" style="display:flex;gap:7px;align-items:center;margin-top:12px">
                            <svg viewBox="0 0 24 24" fill="none" stroke="var(--success)" stroke-width="1.6" width="15" height="15"><path d="M20 6 9 17l-5-5"/></svg>
                            Verificación antihumano gestionada de forma segura.
                        </p>
                        <div id="captcha"></div>
                    </div>
                </div>
            </div>

            {{-- ============ PANEL DE VERIFICACIÓN (oculto hasta confirmar el carrito) ============ --}}
            <div id="verify-panel" class="card hidden">
                <div class="section-head">
                    <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg></span>
                    <h2>Verifica tu correo</h2>
                </div>
                <div class="card-body">
                    <p class="page-sub" style="margin-bottom:16px">Ingresa el código de 6 dígitos que enviamos a <strong id="verify-email" style="color:var(--ink)"></strong>.</p>
                    <input type="text" id="otp" class="otp-input" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="••••••">
                    <p class="err" id="otp-err"></p>
                    <div style="display:flex; gap:14px; align-items:center; margin-top:18px; flex-wrap:wrap">
                        <button type="button" class="btn btn-primary" id="otp-verify">Verificar y continuar al pago</button>
                        <button type="button" class="linklike" id="otp-resend">Reenviar código</button>
                        <button type="button" class="linklike" id="otp-back" style="color:var(--muted)">Cambiar datos</button>
                    </div>
                </div>
            </div>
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
                        <button type="button" class="btn btn-primary btn-block" id="submit-account">Continuar al pago</button>
                        <a class="btn btn-ghost btn-block" href="{{ $cartUrl }}">Volver al carrito</a>
                    </div>
                    <div class="snote">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/><path d="m9 12 2 2 4-4"/></svg>
                        El cobro es seguro. El comprobante y el acceso al portal llegan a tu correo tras el pago.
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
    var PAY_URL = @json($payUrl);

    var el = function (id) { return document.getElementById(id); };
    var sessionId = null;

    function setErr(field, msg) {
        var p = document.querySelector('[data-err="' + field + '"]');
        if (p) { p.textContent = msg || ''; p.classList.toggle('show', !!msg); }
    }
    function clearErrs() {
        document.querySelectorAll('.err').forEach(function (p) { p.classList.remove('show'); p.textContent = ''; });
    }

    // Comprobante + ayuda según tipo de documento
    var docHints = { dni: 'DNI: 8 dígitos.', ruc: 'RUC: 11 dígitos.', ce: 'Carné de extranjería.', passport: 'Número de pasaporte.', foreign_tax_id: 'Identificación tributaria del extranjero.' };
    function refreshDoc() {
        var t = el('f-doctype').value;
        el('comprobante-label').textContent = (t === 'ruc') ? 'Factura electrónica' : 'Boleta de venta';
        el('doc-hint').textContent = docHints[t] || '';
    }
    el('f-doctype').addEventListener('change', refreshDoc);
    // Preseleccionar según lo elegido en el Carrito
    try {
        var pref = localStorage.getItem('hub_comprobante');
        if (pref === 'ruc') { el('f-doctype').value = 'ruc'; }
    } catch (e) {}
    refreshDoc();

    function showVerify(email) {
        el('verify-email').textContent = email;
        el('account-form').classList.add('hidden');
        el('verify-panel').classList.remove('hidden');
        el('submit-account').classList.add('hidden');
        el('otp').focus();
    }
    function showForm() {
        el('verify-panel').classList.add('hidden');
        el('account-form').classList.remove('hidden');
        el('submit-account').classList.remove('hidden');
    }

    // Enviar: confirmar carrito → crear checkout session → enviar código
    var submit = el('submit-account');
    submit.addEventListener('click', function () {
        clearErrs();
        var name = el('f-name').value.trim();
        var email = el('f-email').value.trim();
        var docType = el('f-doctype').value;
        var docNum = el('f-docnum').value.trim();
        var terms = el('f-terms').checked;

        var ok = true;
        if (!name) { setErr('name', 'Ingresa tu nombre o razón social.'); ok = false; }
        if (!email) { setErr('email', 'Ingresa tu correo electrónico.'); ok = false; }
        if (!docNum) { setErr('doc_number', 'Ingresa tu número de documento.'); ok = false; }
        if (!terms) { setErr('accept_terms', 'Debes aceptar los términos para continuar.'); ok = false; }
        if (!ok) { return; }

        submit.disabled = true;
        submit.innerHTML = '<span class="spin"></span> Enviando código…';

        window.hubFetch('POST', API + '/public/checkout-sessions', {
            cart_token: TOKEN, name: name, email: email,
            doc_type: docType, doc_number: docNum,
            accept_terms: true, captcha_token: null,
            accepted_legal_document_version_ids: []
        }).then(function (r) {
            return r.json().then(function (j) { return { status: r.status, body: j }; });
        }).then(function (res) {
            submit.disabled = false;
            submit.textContent = 'Continuar al pago';
            if (res.status === 201) {
                var data = res.body.data || res.body;
                sessionId = data.id;
                showVerify(email);
                return;
            }
            // Errores de validación
            var errs = (res.body && res.body.errors) || {};
            if (errs.name) { setErr('name', errs.name[0]); }
            if (errs.email) { setErr('email', errs.email[0]); }
            if (errs.doc_number) { setErr('doc_number', errs.doc_number[0]); }
            if (errs.doc_type) { setErr('doc_number', errs.doc_type[0]); }
            if (!Object.keys(errs).length) {
                setErr('email', (res.body && (res.body.detail || res.body.message)) || 'No pudimos confirmar tu compra. Revisa los datos.');
            }
        }).catch(function () {
            submit.disabled = false;
            submit.textContent = 'Continuar al pago';
            setErr('email', 'No pudimos conectar. Inténtalo de nuevo.');
        });
    });

    // Verificar código → ir a pago
    el('otp-verify').addEventListener('click', function () {
        var code = (el('otp').value || '').trim();
        var errp = el('otp-err');
        errp.classList.remove('show');
        if (code.length < 4) { errp.textContent = 'Ingresa el código completo.'; errp.classList.add('show'); return; }
        var btn = el('otp-verify');
        btn.disabled = true; btn.innerHTML = '<span class="spin"></span> Verificando…';
        window.hubFetch('POST', API + '/public/checkout-sessions/' + sessionId + '/verify-email', { cart_token: TOKEN, code: code }).then(function (r) {
            return r.json().then(function (j) { return { status: r.status, body: j }; });
        }).then(function (res) {
            if (res.status >= 200 && res.status < 300) {
                try { document.cookie = 'hub_checkout=' + sessionId + '; path=/; max-age=1800; samesite=lax'; } catch (e) {}
                window.location.href = PAY_URL + '&s=' + sessionId;
                return;
            }
            btn.disabled = false; btn.textContent = 'Verificar y continuar al pago';
            errp.textContent = (res.body && (res.body.detail || res.body.message)) || 'El código no es válido o venció.';
            errp.classList.add('show');
        }).catch(function () {
            btn.disabled = false; btn.textContent = 'Verificar y continuar al pago';
            errp.textContent = 'No pudimos conectar. Inténtalo de nuevo.';
            errp.classList.add('show');
        });
    });

    // Reenviar con enfriamiento
    var resend = el('otp-resend');
    resend.addEventListener('click', function () {
        if (!sessionId) { return; }
        resend.disabled = true;
        var left = 60;
        resend.textContent = 'Reenviar en ' + left + ' s';
        var t = setInterval(function () {
            left--;
            if (left <= 0) { clearInterval(t); resend.disabled = false; resend.textContent = 'Reenviar código'; }
            else { resend.textContent = 'Reenviar en ' + left + ' s'; }
        }, 1000);
        window.hubFetch('POST', API + '/public/checkout-sessions/' + sessionId + '/resend-verification', { cart_token: TOKEN });
    });

    el('otp-back').addEventListener('click', showForm);
})();
</script>
@endpush
