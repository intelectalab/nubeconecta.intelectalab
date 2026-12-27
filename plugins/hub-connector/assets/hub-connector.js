/* Hub Connector: selector de moneda (docs/13 §8). Solo cambia qué precio se ve;
   la elección se guarda en localStorage, sin cookie ni dato personal. */
(function () {
    'use strict';
    var KEY = 'hubConnectorCurrency';

    function read() {
        try { return window.localStorage.getItem(KEY); } catch (e) { return null; }
    }

    function write(value) {
        try { window.localStorage.setItem(KEY, value); } catch (e) { /* sin almacenamiento */ }
    }

    function apply(currency, announce) {
        var prices = document.querySelectorAll('.hub-price[data-currency]');
        var available = false;
        prices.forEach(function (el) { if (el.getAttribute('data-currency') === currency) { available = true; } });
        if (!available) { return; }
        // Por grupo (los precios hermanos de un mismo plan): si el plan no tiene
        // precio en la moneda elegida, sigue mostrando el suyo en vez de quedar vacío.
        var groups = [];
        prices.forEach(function (el) {
            var parent = el.parentNode;
            if (groups.indexOf(parent) === -1) { groups.push(parent); }
        });
        groups.forEach(function (parent) {
            var own = [];
            prices.forEach(function (el) { if (el.parentNode === parent) { own.push(el); } });
            var has = own.some(function (el) { return el.getAttribute('data-currency') === currency; });
            var show = has ? currency : own[0].getAttribute('data-currency');
            own.forEach(function (el) { el.hidden = el.getAttribute('data-currency') !== show; });
        });
        document.querySelectorAll('[data-hub-currency]').forEach(function (btn) {
            btn.setAttribute('aria-pressed', btn.getAttribute('data-hub-currency') === currency ? 'true' : 'false');
        });
        if (announce) {
            document.querySelectorAll('[data-hub-currency-status]').forEach(function (el) { el.textContent = currency; });
        }
    }

    document.addEventListener('click', function (event) {
        var btn = event.target.closest ? event.target.closest('[data-hub-currency]') : null;
        if (!btn) { return; }
        var currency = btn.getAttribute('data-hub-currency');
        if (currency !== 'PEN' && currency !== 'USD') { return; }
        write(currency);
        apply(currency, true);
    });

    function init() {
        var saved = read();
        if (saved === 'PEN' || saved === 'USD') { apply(saved, false); }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

/* Hub Connector: [hub_formulario] (docs/13 §9). Envía sin recargar a la ruta de
   reenvío del plugin, con Idempotency-Key por intento (un doble clic no duplica);
   errores 422 junto a cada campo, 429 con aviso de esperar. */
(function () {
    'use strict';
    var FIELDS = ['name', 'email', 'phone', 'company', 'message', 'consent'];
    var MSG = {
        required: 'Completa este campo.',
        email: 'Escribe un correo válido.',
        consent: 'Debes aceptar para continuar.',
        summary: 'Revisa los campos marcados.',
        sending: 'Enviando…',
        error: 'No pudimos enviar tu mensaje. Inténtalo más tarde.'
    };

    function uid() {
        if (window.crypto && window.crypto.randomUUID) { return window.crypto.randomUUID(); }
        return 'hub-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
    }

    function setError(form, name, message) {
        var input = form.querySelector('[name="' + name + '"]');
        if (!input) { return; }
        var box = document.getElementById(input.id + '-error');
        if (message) { input.setAttribute('aria-invalid', 'true'); } else { input.removeAttribute('aria-invalid'); }
        if (box) { box.textContent = message || ''; }
    }

    function localErrors(form) {
        var errors = {};
        FIELDS.forEach(function (name) {
            var input = form.querySelector('[name="' + name + '"]');
            if (!input) { return; }
            if (input.type === 'checkbox') {
                if (input.required && !input.checked) { errors[name] = MSG.consent; }
            } else if (input.required && input.value.trim() === '') {
                errors[name] = MSG.required;
            } else if (name === 'email' && input.value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(input.value.trim())) {
                errors[name] = MSG.email;
            }
        });
        return errors;
    }

    function show(form, errors) {
        var summary = form.querySelector('.hub-form__summary');
        var first = null;
        FIELDS.forEach(function (name) {
            setError(form, name, errors[name] || '');
            if (errors[name] && !first) { first = form.querySelector('[name="' + name + '"]'); }
        });
        if (summary) {
            summary.hidden = !first;
            summary.textContent = first ? MSG.summary : '';
        }
        if (first) { first.focus(); }
    }

    function utm() {
        var out = {};
        try {
            var params = new URLSearchParams(window.location.search);
            ['source', 'medium', 'campaign', 'term', 'content'].forEach(function (k) {
                var v = params.get('utm_' + k);
                if (v) { out[k] = v.slice(0, 120); }
            });
        } catch (e) { /* sin URLSearchParams */ }
        return out;
    }

    /* «Elegir plan» llega con ?plan=<código>&nombre=<plan>: se escribe en el mensaje
       de cotización (si está vacío) para que el asesor sepa qué plan se eligió. */
    function prefillPlan() {
        var plan = '', name = '';
        try {
            var params = new URLSearchParams(window.location.search);
            plan = (params.get('plan') || '').slice(0, 80);
            name = (params.get('nombre') || '').slice(0, 120);
        } catch (e) { return; }
        if (!/^[A-Za-z0-9_-]+$/.test(plan)) { return; }
        var action = '';
        try { action = new URLSearchParams(window.location.search).get('accion') || ''; } catch (e) { /* sin URLSearchParams */ }
        var text;
        if (plan === 'dominio') {
            /* Buscador de dominios: el nombre es el dominio (miempresa.pe) o solo el nombre buscado. */
            if (!/^[a-z0-9][a-z0-9.-]{0,130}$/.test(name)) { return; }
            text = action === 'transferir' ? 'Quiero transferir el dominio ' + name + ' a su servicio.'
                : action === 'consultar' ? 'Quiero consultar la disponibilidad del dominio ' + name + '.'
                : 'Quiero registrar el dominio ' + name + '.';
        } else {
            text = 'Quiero cotizar el plan ' + (name || plan) + '.';
        }
        document.querySelectorAll('form[data-hub-form] textarea[name="message"]').forEach(function (box) {
            if (box.value.trim() === '') { box.value = text; }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', prefillPlan);
    } else {
        prefillPlan();
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || !form.matches || !form.matches('form[data-hub-form]')) { return; }
        event.preventDefault();
        if (form.getAttribute('aria-busy') === 'true') { return; }
        var status = form.querySelector('.hub-form__status');
        var errors = localErrors(form);
        show(form, errors);
        if (Object.keys(errors).length) { return; }

        var body = { page_url: window.location.href.split('#')[0], utm: utm() };
        ['name', 'email', 'phone', 'company', 'message', 'source', 'website'].forEach(function (name) {
            var input = form.querySelector('[name="' + name + '"]');
            if (input) { body[name] = input.value; }
        });
        var consent = form.querySelector('[name="consent"]');
        body.consent = !!(consent && consent.checked);
        if (!form.dataset.idempotency) { form.dataset.idempotency = uid(); }

        var button = form.querySelector('button[type="submit"]');
        form.setAttribute('aria-busy', 'true');
        if (button) { button.disabled = true; }
        if (status) { status.textContent = MSG.sending; status.className = 'hub-form__status'; }

        fetch(form.getAttribute('data-action'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Hub-Form-Nonce': form.getAttribute('data-nonce') || '',
                'Idempotency-Key': form.dataset.idempotency
            },
            body: JSON.stringify(body)
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (json) { return { status: response.status, json: json }; });
        }).then(function (result) {
            var json = result.json || {};
            if (result.status === 202) {
                var redirect = json.redirect_url || form.getAttribute('data-redirect');
                if (redirect && /^https:\/\//.test(redirect)) { window.location.assign(redirect); return; }
                form.reset();
                delete form.dataset.idempotency;
                if (status) { status.textContent = json.message || form.getAttribute('data-success'); status.className = 'hub-form__status hub-form__status--ok'; }
                return;
            }
            if (result.status === 422 && json.errors) {
                var mapped = {};
                Object.keys(json.errors).forEach(function (k) { mapped[k] = (json.errors[k] || [])[0] || MSG.required; });
                show(form, mapped);
                if (status) { status.textContent = ''; }
                return;
            }
            if (status) { status.textContent = json.message || MSG.error; status.className = 'hub-form__status hub-form__status--error'; }
        }).catch(function () {
            if (status) { status.textContent = MSG.error; status.className = 'hub-form__status hub-form__status--error'; }
        }).then(function () {
            form.removeAttribute('aria-busy');
            if (button) { button.disabled = false; }
        });
    });
})();

/* Hub Connector: pestañas de [hub_planes vista="hero"] (patrón WAI-ARIA tabs con
   activación automática: flechas, Inicio y Fin mueven el foco y muestran el panel). */
(function () {
    'use strict';

    function select(tab, focus) {
        var list = tab.closest('[role="tablist"]');
        var root = tab.closest('[data-hub-tabs]');
        if (!list || !root) { return; }
        list.querySelectorAll('[role="tab"]').forEach(function (t) {
            var on = t === tab;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            if (on) { t.removeAttribute('tabindex'); } else { t.setAttribute('tabindex', '-1'); }
            var panel = document.getElementById(t.getAttribute('aria-controls'));
            if (panel) { panel.hidden = !on; }
        });
        if (focus) { tab.focus(); }
        if (tab.scrollIntoView && list.scrollWidth > list.clientWidth) {
            tab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        }
    }

    document.addEventListener('click', function (event) {
        var tab = event.target.closest ? event.target.closest('[data-hub-tabs] [role="tab"]') : null;
        if (tab) { select(tab, false); }
    });

    document.addEventListener('keydown', function (event) {
        var tab = event.target.closest ? event.target.closest('[data-hub-tabs] [role="tab"]') : null;
        if (!tab) { return; }
        var tabs = Array.prototype.slice.call(tab.closest('[role="tablist"]').querySelectorAll('[role="tab"]'));
        var i = tabs.indexOf(tab);
        var next = null;
        if (event.key === 'ArrowRight') { next = tabs[(i + 1) % tabs.length]; }
        if (event.key === 'ArrowLeft') { next = tabs[(i - 1 + tabs.length) % tabs.length]; }
        if (event.key === 'Home') { next = tabs[0]; }
        if (event.key === 'End') { next = tabs[tabs.length - 1]; }
        if (next) {
            event.preventDefault();
            select(next, true);
        }
    });
})();

/* Hub Connector: disponibilidad en /dominios/?q= (D-35). La página es cacheable; el navegador
   pregunta a la ruta REST del plugin (con nonce) y rellena estado y botón de cada extensión.
   Sin JavaScript, o si falla la consulta, quedan los precios y el botón a cotización. */
(function () {
    'use strict';
    var MAX = 8;
    var MSG = {
        checking: 'Comprobando disponibilidad…',
        done: 'Disponibilidad actualizada.',
        failed: 'No pudimos comprobar la disponibilidad ahora. Estos son los precios; te confirmamos al cotizar.',
        limited: 'Hiciste muchas consultas seguidas. Intenta de nuevo en unos minutos.',
        available: 'Disponible', registered: 'Registrado', unknown: 'No pudimos verificar',
        want: 'Lo quiero', transfer: '¿Es tuyo? Transfiérelo', consult: 'Consultar'
    };

    function link(url, text, aria, cls) {
        var a = document.createElement('a');
        a.href = url;
        a.className = cls;
        a.textContent = text;
        a.setAttribute('aria-label', aria);
        return a;
    }

    function setFallback(root, show) {
        root.querySelectorAll('[data-hub-fallback]').forEach(function (el) { el.hidden = !show; });
    }

    function apply(root, row, item) {
        var domain = item.domain || (root.getAttribute('data-name') + '.' + item.tld);
        var state = row.querySelector('[data-hub-state]');
        var price = row.querySelector('[data-hub-price]');
        var action = row.querySelector('[data-hub-action]');
        var quote = root.getAttribute('data-quote') || '';
        var contact = root.getAttribute('data-contact') || '';
        var q = '?plan=dominio&nombre=' + encodeURIComponent(domain);
        state.textContent = '';
        action.textContent = '';
        row.setAttribute('data-status', item.status);
        var badge = document.createElement('span');
        badge.className = 'hub-dsearch__badge hub-dsearch__badge--' + item.status;
        badge.textContent = MSG[item.status] || MSG.unknown;
        state.appendChild(badge);
        if (price) { price.hidden = item.status !== 'available'; }
        if (item.status === 'available') {
            action.appendChild(link(quote + q + '&accion=registrar', MSG.want, MSG.want + ' ' + domain, 'hub-button hub-dsearch__want'));
        } else if (item.status === 'registered') {
            if (item.allows_transfer_in) {
                action.appendChild(link(contact + q + '&accion=transferir', MSG.transfer, MSG.transfer + ' ' + domain, 'hub-dsearch__link'));
            }
        } else {
            action.appendChild(link(contact + q + '&accion=consultar', MSG.consult, MSG.consult + ' ' + domain, 'hub-button hub-dsearch__ask'));
        }
    }

    function request(root, tlds, signal) {
        var base = root.getAttribute('data-endpoint');
        var url = base + (base.indexOf('?') < 0 ? '?' : '&')
            + 'name=' + encodeURIComponent(root.getAttribute('data-name')) + '&tlds=' + encodeURIComponent(tlds.join(','));
        return fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Accept': 'application/json', 'X-Hub-Domain-Nonce': root.getAttribute('data-nonce') || '' },
            signal: signal
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (json) { return { status: response.status, json: json }; });
        });
    }

    function run(root) {
        var rows = {};
        var order = [];
        root.querySelectorAll('[data-hub-row]').forEach(function (row) {
            var tld = row.getAttribute('data-tld');
            if (tld) { rows[tld] = row; order.push(tld); }
        });
        var live = root.querySelector('[data-hub-live]');
        if (!order.length || !root.getAttribute('data-endpoint') || !window.fetch) { return; }
        var controller = window.AbortController ? new AbortController() : null;
        var timer = controller ? window.setTimeout(function () { controller.abort(); }, 25000) : null;
        var chunks = [];
        for (var i = 0; i < order.length; i += MAX) { chunks.push(order.slice(i, i + MAX)); }
        root.setAttribute('aria-busy', 'true');
        if (live) { live.textContent = MSG.checking; }
        var applied = 0;
        var problem = '';

        chunks.reduce(function (chain, chunk) {
            return chain.then(function () {
                if (problem) { return null; }
                return request(root, chunk, controller ? controller.signal : undefined).then(function (result) {
                    if (result.status !== 200 || !result.json || !result.json.results) {
                        problem = result.status === 429 ? 'limited' : 'failed';
                        return;
                    }
                    result.json.results.forEach(function (item) {
                        if (item && rows[item.tld]) { apply(root, rows[item.tld], item); applied++; }
                    });
                });
            });
        }, Promise.resolve()).catch(function () {
            problem = 'failed';
        }).then(function () {
            if (timer) { window.clearTimeout(timer); }
            root.removeAttribute('aria-busy');
            if (applied > 0) { setFallback(root, false); }
            if (live) {
                live.textContent = problem ? MSG[problem] : MSG.done;
                if (problem) { live.classList.add('hub-dsearch__status--error'); }
            }
        });
    }

    function init() {
        document.querySelectorAll('[data-hub-availability]').forEach(run);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

/* Hub Connector: checkout de autoservicio ([hub_checkout]). Envía los datos al
   relay del plugin con nonce y redirige a Mercado Pago (Checkout Pro). */
(function () {
    'use strict';
    function uid() { return 'co-' + Math.random().toString(36).slice(2) + Date.now().toString(36); }
    function setStatus(form, msg, cls) {
        var s = form.querySelector('.hub-form__status');
        if (s) { s.textContent = msg || ''; s.className = 'hub-form__status' + (cls ? ' ' + cls : ''); }
    }
    function clearErrors(form) {
        form.querySelectorAll('[data-error]').forEach(function (el) { el.textContent = ''; });
    }
    function showErrors(form, errors) {
        Object.keys(errors).forEach(function (k) {
            var el = form.querySelector('[data-error="' + k + '"]');
            if (el) { el.textContent = Array.isArray(errors[k]) ? (errors[k][0] || '') : String(errors[k]); }
        });
    }
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || !form.matches || !form.matches('form[data-hub-checkout]')) { return; }
        event.preventDefault();
        if (form.getAttribute('aria-busy') === 'true') { return; }
        clearErrors(form);

        var body = {};
        ['plan_id', 'currency', 'name', 'email', 'doc_type', 'doc_number', 'domain', 'coupon_code'].forEach(function (name) {
            var input = form.querySelector('[name="' + name + '"]');
            if (input) { body[name] = (input.value || '').trim(); }
        });
        if (!body.coupon_code) { delete body.coupon_code; }
        var addons = [];
        form.querySelectorAll('input[name="addons[]"]').forEach(function (el) {
            if ((el.type === 'hidden' || el.checked) && el.value) { addons.push(el.value); }
        });
        if (addons.length) { body.addons = addons; }
        var local = {};
        if (!body.name) { local.name = 'Ingresa tu nombre o razón social.'; }
        if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(body.email || '')) { local.email = 'Ingresa un correo válido.'; }
        if (!body.doc_number) { local.doc_number = 'Ingresa tu número de documento.'; }
        if (!body.plan_id) { local.plan_id = 'Falta el plan.'; }
        if (Object.keys(local).length) { showErrors(form, local); setStatus(form, 'Revisa los campos marcados.', ''); return; }

        if (!form.dataset.idempotency) { form.dataset.idempotency = uid(); }
        var button = form.querySelector('button[type="submit"]');
        form.setAttribute('aria-busy', 'true');
        if (button) { button.disabled = true; }
        setStatus(form, 'Redirigiendo a Mercado Pago…', '');

        fetch(form.getAttribute('data-action'), {
            method: 'POST', credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json', 'Accept': 'application/json',
                'X-Hub-Checkout-Nonce': form.getAttribute('data-nonce') || '',
                'Idempotency-Key': form.dataset.idempotency
            },
            body: JSON.stringify(body)
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (json) { return { status: response.status, json: json }; });
        }).then(function (result) {
            var json = result.json || {};
            if (result.status === 200 && json.redirect_url && /^https:\/\//.test(json.redirect_url)) {
                window.location.assign(json.redirect_url); return;
            }
            form.removeAttribute('aria-busy'); if (button) { button.disabled = false; }
            delete form.dataset.idempotency;
            if (result.status === 422 && json.errors) {
                var mapped = {};
                Object.keys(json.errors).forEach(function (k) { mapped[k] = (json.errors[k] || [])[0] || ''; });
                showErrors(form, mapped);
                setStatus(form, 'Revisa los datos e inténtalo de nuevo.', '');
                return;
            }
            setStatus(form, json.message || 'No se pudo iniciar el pago. Inténtalo de nuevo.', '');
        }).catch(function () {
            form.removeAttribute('aria-busy'); if (button) { button.disabled = false; }
            delete form.dataset.idempotency;
            setStatus(form, 'Error de conexión. Inténtalo de nuevo.', '');
        });
    });
})();

/* Disponibilidad del dominio en el checkout de autoservicio (data-hub-checkout):
   comprueba en tiempo real, vía el relay de dominios del plugin (RDAP/WHOIS), si el
   dominio escrito está libre. Es informativo; el campo es opcional y no bloquea el pago. */
(function () {
    'use strict';
    if (!window.fetch) { return; }
    var LABEL = {
        checking: 'Comprobando disponibilidad…',
        available: '✓ Disponible',
        registered: '✕ Ya está registrado',
        unknown: 'No pudimos comprobarlo ahora',
        hint: 'Incluye la extensión, por ejemplo .pe o .com',
        invalid: 'Escribe un dominio válido (letras, números y guiones)',
        error: 'No pudimos comprobar la disponibilidad ahora'
    };
    function parse(value) {
        var v = (value || '').trim().toLowerCase().replace(/^https?:\/\//, '').replace(/\/.*$/, '');
        if (v === '') { return { empty: true }; }
        var dot = v.indexOf('.');
        if (dot < 1) { return { hint: true }; }
        var name = v.slice(0, dot);
        var tld = v.slice(dot + 1).replace(/\.$/, '');
        if (!/^[a-z0-9-]{1,63}$/.test(name) || !/^[a-z0-9-]{1,30}(\.[a-z0-9-]{1,30}){0,2}$/.test(tld)) {
            return { invalid: true };
        }
        return { name: name, tld: tld };
    }
    function wire(form) {
        var input = form.querySelector('input[name="domain"]');
        var state = form.querySelector('[data-domain-state]');
        var endpoint = form.getAttribute('data-domain-endpoint');
        var nonce = form.getAttribute('data-domain-nonce') || '';
        if (!input || !state || !endpoint) { return; }
        var timer = null, controller = null, token = 0;
        function set(text, status) {
            state.textContent = text || '';
            state.setAttribute('data-status', status || '');
        }
        function check() {
            var parsed = parse(input.value);
            if (parsed.empty) { set('', ''); return; }
            if (parsed.hint) { set(LABEL.hint, 'hint'); return; }
            if (parsed.invalid) { set(LABEL.invalid, 'invalid'); return; }
            var mine = ++token;
            if (controller) { try { controller.abort(); } catch (e) {} }
            controller = window.AbortController ? new AbortController() : null;
            set(LABEL.checking, 'checking');
            var url = endpoint + (endpoint.indexOf('?') < 0 ? '?' : '&')
                + 'name=' + encodeURIComponent(parsed.name) + '&tlds=' + encodeURIComponent(parsed.tld);
            fetch(url, {
                credentials: 'same-origin', cache: 'no-store',
                headers: { 'Accept': 'application/json', 'X-Hub-Domain-Nonce': nonce },
                signal: controller ? controller.signal : undefined
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) { return { status: r.status, json: j }; });
            }).then(function (res) {
                if (mine !== token) { return; }
                var results = res.json && res.json.results;
                if (res.status === 200 && results && results.length) {
                    var st = results[0].status;
                    set(LABEL[st] || LABEL.unknown, st);
                } else {
                    set(LABEL.error, 'error');
                }
            }).catch(function () {
                if (mine === token) { set(LABEL.error, 'error'); }
            });
        }
        input.addEventListener('input', function () {
            if (timer) { window.clearTimeout(timer); }
            timer = window.setTimeout(check, 600);
        });
        input.addEventListener('blur', function () {
            if (timer) { window.clearTimeout(timer); }
            check();
        });
    }
    function init() {
        var forms = document.querySelectorAll('form[data-hub-checkout][data-domain-endpoint]');
        for (var i = 0; i < forms.length; i++) { wire(forms[i]); }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

/* Previsualización del cupón en el checkout: al pulsar "Aplicar" se valida contra el
   sistema (sin crear nada) y se muestra el descuento y el nuevo total del plan. El
   descuento definitivo lo recalcula el sistema al pagar; esto es solo la vista previa. */
(function () {
    'use strict';
    function fmt(symbol, minor) { return symbol + ' ' + (minor / 100).toFixed(2); }
    function setError(form, msg) {
        var el = form.querySelector('[data-error="coupon_code"]');
        if (el) { el.textContent = msg || ''; }
    }
    function clearApplied(form) {
        if (form.dataset.planMinorBase) {
            form.setAttribute('data-plan-minor', form.dataset.planMinorBase);
            delete form.dataset.planMinorBase;
        }
        var line = form.querySelector('[data-coupon-line]');
        if (line) { line.hidden = true; line.textContent = ''; }
        var ok = form.querySelector('[data-coupon-ok]');
        if (ok) { ok.hidden = true; ok.textContent = ''; }
        if (window.CustomEvent) { form.dispatchEvent(new CustomEvent('hub:recalc')); }
    }
    function apply(form, button) {
        var input = form.querySelector('[name="coupon_code"]');
        var code = ((input && input.value) || '').trim();
        var endpoint = form.getAttribute('data-coupon-endpoint');
        setError(form, '');
        if (!code) { clearApplied(form); return; }
        if (!endpoint) { return; }
        var plan = (form.querySelector('[name="plan_id"]') || {}).value || '';
        var currency = (form.querySelector('[name="currency"]') || {}).value || '';
        button.disabled = true;
        fetch(endpoint, {
            method: 'POST', credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json', 'Accept': 'application/json',
                'X-Hub-Checkout-Nonce': form.getAttribute('data-nonce') || ''
            },
            body: JSON.stringify({ plan_id: plan, currency: currency, coupon_code: code })
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) { return { status: r.status, json: j }; });
        }).then(function (res) {
            button.disabled = false;
            var j = res.json || {};
            if (res.status === 200 && j.ok && j.data) {
                var d = j.data;
                var symbol = form.getAttribute('data-symbol') || 'S/';
                var discountGross = (d.original_minor || 0) - (d.amount_minor || 0);
                if (!form.dataset.planMinorBase) { form.dataset.planMinorBase = form.getAttribute('data-plan-minor') || '0'; }
                form.setAttribute('data-plan-minor', String(d.amount_minor || 0));
                var line = form.querySelector('[data-coupon-line]');
                if (line) { line.textContent = 'Cupón ' + (d.code || code) + ': −' + fmt(symbol, discountGross); line.hidden = false; }
                var ok = form.querySelector('[data-coupon-ok]');
                if (ok) { ok.textContent = 'Cupón aplicado. El plan queda en ' + fmt(symbol, d.amount_minor || 0) + '.'; ok.hidden = false; }
                if (window.CustomEvent) { form.dispatchEvent(new CustomEvent('hub:recalc')); }
                return;
            }
            clearApplied(form);
            if (res.status === 422 && j.errors && j.errors.coupon_code) {
                setError(form, (j.errors.coupon_code || [])[0] || 'El cupón no es válido.');
            } else {
                setError(form, j.message || 'No se pudo validar el cupón. Inténtalo de nuevo.');
            }
        }).catch(function () {
            button.disabled = false;
            clearApplied(form);
            setError(form, 'Error de conexión. Inténtalo de nuevo.');
        });
    }
    document.addEventListener('click', function (event) {
        var button = event.target && event.target.closest ? event.target.closest('[data-coupon-apply]') : null;
        if (!button) { return; }
        var form = button.closest('form[data-hub-checkout]');
        if (form) { event.preventDefault(); apply(form, button); }
    });
    // Editar el código descarta el estado aplicado: nunca se muestra un descuento obsoleto.
    document.addEventListener('input', function (event) {
        var t = event.target;
        if (t && t.name === 'coupon_code') {
            var form = t.closest && t.closest('form[data-hub-checkout]');
            if (form && form.dataset.planMinorBase) { clearApplied(form); }
        }
    });
})();

/* Total con servicios adicionales en el checkout: suma el precio del plan y de los
   complementos obligatorios + los opcionales marcados (precios con IGV del servidor). */
(function () {
    'use strict';
    function wire(form) {
        var totalEl = form.querySelector('[data-checkout-total]');
        if (!totalEl) { return; }
        var symbol = form.getAttribute('data-symbol') || 'S/';
        var boxes = form.querySelectorAll('input[name="addons[]"]');
        function update() {
            // Relee data-plan-minor cada vez: el cupón lo baja al neto con descuento.
            var sum = parseInt(form.getAttribute('data-plan-minor') || '0', 10) || 0;
            for (var i = 0; i < boxes.length; i++) {
                var el = boxes[i];
                if (el.type === 'hidden' || el.checked) {
                    sum += parseInt(el.getAttribute('data-addon-price') || '0', 10) || 0;
                }
            }
            totalEl.textContent = 'Total: ' + symbol + ' ' + (sum / 100).toFixed(2);
            totalEl.hidden = false;
        }
        for (var j = 0; j < boxes.length; j++) {
            if (boxes[j].type === 'checkbox') { boxes[j].addEventListener('change', update); }
        }
        form.addEventListener('hub:recalc', update);
        update();
    }
    function init() {
        var forms = document.querySelectorAll('form[data-hub-checkout][data-plan-minor]');
        for (var i = 0; i < forms.length; i++) { wire(forms[i]); }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

/* Solicitud de datos personales (ARCO) de [hub_datos_personales]: envía el formulario
   al relay del plugin con nonce y muestra la constancia (código de seguimiento). */
(function () {
    'use strict';
    var FIELDS = ['request_type', 'requester_name', 'requester_email', 'requester_document_type', 'requester_document_number', 'detail', 'website'];
    function setStatus(form, msg) { var s = form.querySelector('.hub-form__status'); if (s) { s.textContent = msg || ''; } }
    function clearErrors(form) { form.querySelectorAll('[data-error]').forEach(function (el) { el.textContent = ''; }); }
    function showErrors(form, errors) {
        var first = null;
        Object.keys(errors).forEach(function (k) {
            var el = form.querySelector('[data-error="' + k + '"]');
            if (el) { el.textContent = (errors[k] || [])[0] || errors[k] || ''; if (!first) { first = form.querySelector('[name="' + k + '"]'); } }
        });
        if (first && first.focus) { first.focus(); }
    }
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || !form.matches || !form.matches('form[data-hub-privacy]')) { return; }
        event.preventDefault();
        if (form.getAttribute('aria-busy') === 'true') { return; }
        clearErrors(form);

        var body = {};
        FIELDS.forEach(function (name) {
            var input = form.querySelector('[name="' + name + '"]');
            if (input) { body[name] = (input.value || '').trim(); }
        });
        var local = {};
        if (!body.requester_name) { local.requester_name = 'Ingresa tu nombre completo.'; }
        if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(body.requester_email || '')) { local.requester_email = 'Ingresa un correo válido.'; }
        if (!body.requester_document_number) { local.requester_document_number = 'Ingresa tu número de documento.'; }
        if (!body.detail) { local.detail = 'Describe tu solicitud.'; }
        if (Object.keys(local).length) { showErrors(form, local); setStatus(form, 'Revisa los campos marcados.'); return; }

        var button = form.querySelector('button[type="submit"]');
        form.setAttribute('aria-busy', 'true');
        if (button) { button.disabled = true; }
        setStatus(form, 'Enviando tu solicitud…');

        fetch(form.getAttribute('data-action'), {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Hub-Privacy-Nonce': form.getAttribute('data-nonce') || '' },
            body: JSON.stringify(body)
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (json) { return { status: response.status, json: json }; });
        }).then(function (result) {
            form.removeAttribute('aria-busy'); if (button) { button.disabled = false; }
            var json = result.json || {};
            if (result.status === 200 && json.ok && json.data) {
                var done = form.querySelector('[data-privacy-done]');
                var fields = form.querySelector('.hub-privacy__fields');
                if (done) { done.textContent = json.data.message || ('Recibimos tu solicitud. Código: ' + (json.data.code || '')); done.hidden = false; }
                if (fields) { fields.hidden = true; }
                setStatus(form, '');
                return;
            }
            if (result.status === 422 && json.errors) { showErrors(form, json.errors); setStatus(form, 'Revisa los datos e inténtalo de nuevo.'); return; }
            setStatus(form, json.message || 'No se pudo registrar la solicitud. Inténtalo de nuevo.');
        }).catch(function () {
            form.removeAttribute('aria-busy'); if (button) { button.disabled = false; }
            setStatus(form, 'Error de conexión. Inténtalo de nuevo.');
        });
    });
})();

/* Buscador WHOIS propio ([hub_whois]): disponibilidad, precio, datos públicos del registro y
   opciones libres. Todo se escribe como texto (nunca HTML recibido). */
(function () {
    'use strict';
    if (!window.fetch) { return; }
    var STATE = { available: 'Disponible', registered: 'Ocupado', reserved: 'Reservado', unknown: 'No pudimos verificar', unsupported: 'No vendemos esta extensión' };
    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) { n.className = cls; }
        if (text !== undefined && text !== null) { n.textContent = text; }
        return n;
    }
    function money(price) {
        return price ? (price.currency === 'USD' ? 'US$ ' : 'S/ ') + (price.amount_minor / 100).toFixed(2) : '';
    }
    function date(iso) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso || '');
        return m ? m[3] + '/' + m[2] + '/' + m[1] : '';
    }
    function go(base, domain, action, text, cls) {
        var a = el('a', cls, text);
        a.href = base + (base.indexOf('?') < 0 ? '?' : '&') + 'plan=dominio&nombre=' + encodeURIComponent(domain) + '&accion=' + action;
        a.setAttribute('aria-label', text + ' ' + domain);
        return a;
    }
    function details(w) {
        var box = el('details', 'hub-whois__data');
        box.appendChild(el('summary', '', 'Ver datos públicos del dominio'));
        var dl = el('dl');
        [['Registrador', w.registrar], ['Registrado', date(w.created_at)], ['Vence', date(w.expires_at)], ['Servidores DNS', (w.nameservers || []).join(', ')]].forEach(function (p) {
            if (p[1]) { dl.appendChild(el('dt', '', p[0])); dl.appendChild(el('dd', '', p[1])); }
        });
        box.appendChild(dl);
        return dl.childNodes.length ? box : null;
    }
    function row(root, domain, status, price, transfer, whois) {
        var li = el('li');
        li.setAttribute('data-status', status);
        li.appendChild(el('span', 'hub-dsearch__domain', domain));
        li.appendChild(el('span', 'hub-dsearch__state', STATE[status] || STATE.unknown));
        li.appendChild(el('span', 'hub-dsearch__cost', status === 'available' && price ? money({ amount_minor: price.total_minor || price.amount_minor, currency: price.currency }) + (price.total_minor ? (price.tax_included ? ' /año con IGV' : ' /año') : ' + IGV /año') : ''));
        var action = el('span', 'hub-dsearch__action');
        if (status === 'available') {
            action.appendChild(go(root.getAttribute('data-buy'), domain, 'registrar', 'Adquirir dominio', 'hub-button'));
        } else if (transfer) {
            action.appendChild(go(root.getAttribute('data-transfer'), domain, 'transferir', 'Es mío: trasladarlo', 'hub-dsearch__link'));
        }
        li.appendChild(action);
        var more = whois ? details(whois) : null;
        if (more) { li.appendChild(more); }
        return li;
    }
    function wire(root) {
        var form = root.querySelector('form');
        var input = form.querySelector('input[name="nombre"]');
        var live = root.querySelector('[data-hub-live]');
        var out = root.querySelector('[data-hub-out]');
        var button = form.querySelector('button');
        var turn = 0;
        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var value = input.value.trim();
            if (!value) { input.focus(); return; }
            var mine = ++turn;
            out.textContent = '';
            live.textContent = 'Consultando…';
            button.disabled = true;
            var endpoint = root.getAttribute('data-endpoint');
            var url = endpoint + (endpoint.indexOf('?') < 0 ? '?' : '&') + 'domain=' + encodeURIComponent(value)
                + (root.getAttribute('data-tlds') ? '&tlds=' + encodeURIComponent(root.getAttribute('data-tlds')) : '') 
                + '&suggestions=' + (root.getAttribute('data-suggestions') || '1') + '&whois=' + (root.getAttribute('data-whois') || '1') + '&currency=' + root.getAttribute('data-currency');
            fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json', 'X-Hub-Domain-Nonce': root.getAttribute('data-nonce') || '' } })
                .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, json: j }; }); })
                .then(function (res) {
                    if (mine !== turn) { return; }
                    button.disabled = false;
                    if (!res.ok) { live.textContent = res.json.message || 'No pudimos consultar ahora.'; return; }
                    var free = res.json.results.filter(function (r) { return r.status === 'available'; }).length;
                    live.textContent = free === 1 ? '1 dominio disponible.' : free ? free + ' dominios disponibles.' : 'Ese nombre no está libre en las extensiones consultadas.';
                    var ul = el('ul', 'hub-dsearch__list');
                    res.json.results.forEach(function (r) { ul.appendChild(row(root, r.domain, r.status, r.prices && r.prices.register, r.transfer_allowed, r.whois)); });
                    out.appendChild(ul);
                    if (res.json.suggestions.length) {
                        out.appendChild(el('h3', 'hub-dsearch__title', 'También están libres'));
                        var more = el('ul', 'hub-dsearch__list');
                        res.json.suggestions.forEach(function (s) { more.appendChild(row(root, s.domain, 'available', s.register_price, false, null)); });
                        out.appendChild(more);
                    }
                }).catch(function () {
                    if (mine !== turn) { return; }
                    button.disabled = false;
                    live.textContent = 'Error de conexión. Inténtalo de nuevo.';
                });
        });
    }
    function init() { Array.prototype.forEach.call(document.querySelectorAll('[data-hub-whois]'), wire); }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();

/* Compra de un dominio ([hub_comprar_dominio]): cotiza al abrir y lleva a Mercado Pago. */
(function () {
    'use strict';
    if (!window.fetch) { return; }
    var WHY = { registered: 'Este dominio ya no está disponible.', reserved: 'Este dominio está reservado y no se puede registrar.', unknown: 'No pudimos confirmar que esté libre. Inténtalo en unos minutos.' };
    function el(tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text) { n.textContent = text; } return n; }
    function money(q, minor) { return (q.currency === 'USD' ? 'US$ ' : 'S/ ') + (minor / 100).toFixed(2); }
    function call(form, method, query, body) {
        var url = form.getAttribute('data-action');
        return fetch(url + (query ? (url.indexOf('?') < 0 ? '?' : '&') + query : ''), {
            method: method, credentials: 'same-origin', cache: 'no-store',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Hub-Checkout-Nonce': form.getAttribute('data-nonce') || '' },
            body: body ? JSON.stringify(body) : undefined
        }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { status: r.status, json: j || {} }; }); });
    }
    function wire(form) {
        var get = function (name) { return form.querySelector('[name="' + name + '"]'); };
        var box = form.parentNode.querySelector('[data-hub-quote]');
        var button = form.querySelector('button[type="submit"]');
        var status = form.querySelector('.hub-form__status');
        var holder = form.querySelector('[data-field="holder_name"]');
        var key = null;
        function company() { holder.hidden = get('doc_type').value !== 'ruc'; }
        function errors(list) {
            var first = null;
            form.querySelectorAll('[data-error]').forEach(function (e) {
                var name = e.getAttribute('data-error'); var msg = list[name] || ''; e.textContent = msg;
                var input = get(name); if (input) { input.setAttribute('aria-invalid', msg ? 'true' : 'false'); if (msg && !first && input.type !== 'hidden') { first = input; } }
            });
            if (first) { first.focus(); }
        }
        function show(q) {
            box.textContent = '';
            if (!q.purchasable) { box.appendChild(el('p', '', WHY[q.status] || 'La compra en línea no está disponible por ahora. Escríbenos y te ayudamos.')); return; }
            var p = el('p', 'hub-checkout__price'); p.appendChild(el('strong', '', money(q, q.amount_minor))); p.appendChild(el('span', '', ' por 1 año, con IGV')); box.appendChild(p);
            box.appendChild(el('p', 'hub-checkout__tax', money(q, q.subtotal_minor) + ' + IGV ' + money(q, q.tax_minor)));
            if (q.renew_amount_minor) { box.appendChild(el('p', 'hub-checkout__note', 'Renovación: ' + money(q, q.renew_amount_minor) + ' al año, con IGV.')); }
            box.appendChild(el('p', 'hub-checkout__note', 'El dominio se registra cuando se confirma el pago. Hasta entonces no queda reservado.'));
            button.disabled = false;
        }
        get('doc_type').addEventListener('change', company); company();
        call(form, 'GET', 'domain=' + encodeURIComponent(get('domain').value) + '&currency=' + get('currency').value).then(function (r) {
            if (r.status === 200) { show(r.json); } else { box.textContent = r.json.message || 'No pudimos consultar el precio. Recarga la página.'; }
        }).catch(function () { box.textContent = 'Error de conexión. Recarga la página.'; });
        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            if (button.disabled) { return; }
            var body = {}; var missing = {};
            ['domain', 'currency', 'doc_type', 'doc_number', 'name', 'holder_name', 'email', 'phone', 'address', 'city', 'state', 'postal_code', 'country'].forEach(function (name) {
                body[name] = get(name).value.trim();
                if (!body[name] && !(name === 'holder_name' && holder.hidden)) { missing[name] = 'Completa este dato.'; }
            });
            if (holder.hidden) { delete body.holder_name; }
            body.accept_terms = get('accept_terms').checked;
            if (!body.accept_terms) { missing.accept_terms = 'Debes aceptar las condiciones.'; }
            errors(missing);
            if (Object.keys(missing).length) { status.textContent = 'Revisa los campos marcados.'; return; }
            key = key || (window.crypto && crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(16).slice(2));
            body.idempotency_key = key;
            button.disabled = true; status.textContent = 'Abriendo Mercado Pago…';
            call(form, 'POST', '', body).then(function (r) {
                if (r.status === 200 && /^https:\/\//.test(r.json.redirect_url || '')) { window.location.assign(r.json.redirect_url); return; }
                key = null; button.disabled = false;
                var list = {}; Object.keys(r.json.errors || {}).forEach(function (k) { list[k] = (r.json.errors[k] || [])[0] || ''; });
                errors(list);
                status.textContent = r.json.message || 'Revisa los datos e inténtalo de nuevo.';
            }).catch(function () { button.disabled = false; status.textContent = 'Error de conexión. Inténtalo de nuevo.'; });
        });
    }
    function init() { Array.prototype.forEach.call(document.querySelectorAll('form[data-hub-domain-checkout]'), wire); }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
