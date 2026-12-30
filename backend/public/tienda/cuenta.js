// Tienda del Hub — paso 4 (Cuenta + verificación de correo). Datos en la isla #tienda-data.
(function () {
    var D = window.hubTiendaData();
    var API = D.apiBase;
    var TOKEN = D.token;
    var PAY_URL = D.payUrl;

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
