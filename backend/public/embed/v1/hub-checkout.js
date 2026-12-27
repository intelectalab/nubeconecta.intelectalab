/**
 * Hub Checkout — puente de compra para la landing (web comercial).
 *
 * Conecta un formulario de compra de la web con el checkout de autoservicio del
 * sistema: al enviarse, crea la factura del primer periodo y redirige al
 * comprador a Mercado Pago (Checkout Pro). Tras pagar, el sistema da de alta al
 * cliente, avisa al equipo para aprovisionar y envía el correo de bienvenida con
 * el acceso al portal (todo del lado del servidor).
 *
 * Usa la CLAVE PUBLICABLE del sitio (scope embed), segura para el navegador; el
 * origen de la página debe estar en los orígenes permitidos del sitio.
 *
 * Uso: incluir una vez el <script> con data-hub-api y data-hub-key, y marcar el
 * formulario con data-hub-checkout. Los campos se leen por su atributo name:
 *   plan_id (requerido, uuid), name, email, doc_type (ruc|dni|ce|passport|...),
 *   doc_number, accept_terms (casilla, requerida), domain (opcional), coupon_code (opcional), currency (PEN|USD, opcional).
 * La compra desde la web se activa en el panel: Ventas en línea (RN-WCN-026).
 * Ver el bloque de ejemplo al pie de este archivo.
 */
(function () {
  'use strict';

  var script = document.currentScript || (function () {
    var s = document.getElementsByTagName('script');
    return s[s.length - 1];
  })();
  var API = (script && script.getAttribute('data-hub-api') || '').replace(/\/+$/, '');
  var KEY = script && script.getAttribute('data-hub-key') || '';
  if (!API || !KEY) {
    if (window.console) console.error('[hub-checkout] Faltan data-hub-api o data-hub-key en el <script>.');
    return;
  }
  var ENDPOINT = API + '/api/v1/public/wp/checkout';

  // Identificador de idempotencia por formulario: un doble clic o un reintento tras
  // volver no crean dos facturas (el servidor además deduplica por carrito 24 h).
  function newKey() {
    try {
      if (window.crypto && window.crypto.randomUUID) return window.crypto.randomUUID();
    } catch (e) { /* noop */ }
    return 'c-' + Date.now() + '-' + Math.random().toString(16).slice(2);
  }

  function val(form, name) {
    var el = form.elements[name];
    if (!el) return '';
    return (el.value == null ? '' : String(el.value)).trim();
  }

  function setMsg(form, text, kind) {
    var box = form.querySelector('[data-hub-message]');
    if (!box) return;
    box.textContent = text || '';
    box.setAttribute('data-hub-kind', kind || '');
    box.style.display = text ? '' : 'none';
  }

  function firstFieldError(problem) {
    // Problem Details (RFC 9457): errors[campo] = [mensajes]. Devuelve el primero legible.
    if (problem && problem.errors && typeof problem.errors === 'object') {
      for (var k in problem.errors) {
        if (Object.prototype.hasOwnProperty.call(problem.errors, k)) {
          var list = problem.errors[k];
          if (list && list.length) return list[0];
        }
      }
    }
    return (problem && (problem.detail || problem.title)) || '';
  }

  function submit(form) {
    if (form.getAttribute('data-hub-busy') === '1') return;

    var planId = val(form, 'plan_id');
    if (!planId) { setMsg(form, 'Elige un plan para continuar.', 'error'); return; }

    var body = {
      plan_id: planId,
      name: val(form, 'name'),
      email: val(form, 'email'),
      doc_type: val(form, 'doc_type') || 'dni',
      doc_number: val(form, 'doc_number'),
      accept_terms: !!(form.elements.accept_terms && form.elements.accept_terms.checked),
      idempotency_key: form.getAttribute('data-hub-key-idem') || (function () {
        var k = newKey(); form.setAttribute('data-hub-key-idem', k); return k;
      })()
    };
    var domain = val(form, 'domain'); if (domain) body.domain = domain;
    var coupon = val(form, 'coupon_code'); if (coupon) body.coupon_code = coupon;
    var currency = val(form, 'currency'); if (currency) body.currency = currency;

    form.setAttribute('data-hub-busy', '1');
    var btn = form.querySelector('[type="submit"]');
    var btnText = btn ? btn.textContent : '';
    if (btn) { btn.disabled = true; btn.textContent = btn.getAttribute('data-hub-loading') || 'Redirigiendo a pago…'; }
    setMsg(form, '', '');

    fetch(ENDPOINT, {
      method: 'POST',
      headers: { 'Authorization': 'Bearer ' + KEY, 'Accept': 'application/json', 'Content-Type': 'application/json' },
      credentials: 'omit',
      body: JSON.stringify(body)
    }).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (data) { return { status: res.status, data: data }; });
    }).then(function (r) {
      var redirect = r.data && r.data.data && r.data.data.redirect_url;
      if (r.status >= 200 && r.status < 300 && redirect) {
        // Al redirigir se renueva la clave de idempotencia para la próxima compra del navegador.
        form.removeAttribute('data-hub-key-idem');
        window.location.assign(redirect);
        return;
      }
      // Reintento corregido: nueva clave de idempotencia para no chocar con un 4xx previo.
      if (r.status >= 400 && r.status < 500) form.removeAttribute('data-hub-key-idem');
      var msg = r.status === 503
        ? 'El pago no está disponible en este momento. Inténtalo más tarde.'
        : (firstFieldError(r.data) || 'No pudimos iniciar el pago. Revisa tus datos e inténtalo de nuevo.');
      setMsg(form, msg, 'error');
    }).catch(function () {
      setMsg(form, 'No pudimos conectar con el servidor. Revisa tu conexión e inténtalo de nuevo.', 'error');
    }).finally(function () {
      form.removeAttribute('data-hub-busy');
      if (btn) { btn.disabled = false; btn.textContent = btnText; }
    });
  }

  function bind(form) {
    if (form.getAttribute('data-hub-bound') === '1') return;
    form.setAttribute('data-hub-bound', '1');
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      submit(form);
    });
  }

  function init() {
    var forms = document.querySelectorAll('form[data-hub-checkout]');
    for (var i = 0; i < forms.length; i++) bind(forms[i]);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();

/*
  BLOQUE DE EJEMPLO para pegar en la landing (WordPress → bloque HTML personalizado).
  Reemplaza API_ORIGIN, PUBLISHABLE_KEY y el value del plan_id por los reales.

  <form data-hub-checkout>
    <input type="hidden" name="plan_id" value="UUID-DEL-PLAN">
    <input name="name" placeholder="Nombre o razón social" required>
    <input name="email" type="email" placeholder="Correo" required>
    <select name="doc_type">
      <option value="dni">DNI</option>
      <option value="ruc">RUC</option>
    </select>
    <input name="doc_number" placeholder="Número de documento" required>
    <input name="domain" placeholder="midominio.com (si aplica)">
    <label><input type="checkbox" name="accept_terms" value="1" required> Acepto las <a href="/terminos-y-condiciones">condiciones</a></label>
    <p data-hub-message style="display:none"></p>
    <button type="submit" data-hub-loading="Redirigiendo a pago…">Comprar</button>
  </form>
  <script src="API_ORIGIN/embed/v1/hub-checkout.js" data-hub-api="API_ORIGIN" data-hub-key="PUBLISHABLE_KEY"></script>
*/
