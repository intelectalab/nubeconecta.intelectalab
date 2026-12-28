/*!
 * hub-embed.js — Widget embebible de NubeConecta para webs a medida (docs/15).
 * ES2019, sin dependencias. Dibuja cada <div data-hub-block> en su Shadow DOM,
 * leyendo en vivo los endpoints públicos /api/v1/public/wp/* con la clave
 * publicable (scope embed). Nunca inserta HTML sin sanear: todo se construye con
 * textContent salvo el cuerpo de documentos legales, que el sistema ya sanea.
 */
(function () {
  'use strict';
  var script = document.currentScript || (function () { var s = document.getElementsByTagName('script'); return s[s.length - 1]; })();
  if (!script) return;
  var KEY = script.getAttribute('data-hub-key') || '';
  if (!KEY) { if (window.console) console.warn('[hub-embed] falta data-hub-key en el <script>'); return; }
  var ORIGIN = (function () { try { return new URL(script.src, location.href).origin; } catch (e) { return location.origin; } })();
  var API = ORIGIN + '/api/v1/public/wp';
  var LANG = (script.getAttribute('data-idioma') || 'es').slice(0, 2);
  var state = { currency: (script.getAttribute('data-moneda') || 'PEN').toUpperCase() === 'USD' ? 'USD' : 'PEN' };
  var blocks = [];
  // Compra en línea: hace falta la página de condiciones de la propia web y que el sistema la tenga activa.
  var TERMS = (function () { var v = script.getAttribute('data-condiciones'); if (!v) return ''; try { var u = new URL(v, location.href); return /^https?:$/.test(u.protocol) ? u.href : ''; } catch (e) { return ''; } })();
  var shop = { enabled: false, domains_enabled: false };

  /* -------- utilidades -------- */
  var cache = {};
  function api(path, params) {
    var qs = '';
    if (params) {
      var parts = [];
      for (var k in params) { if (params[k] != null && params[k] !== '') parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(params[k])); }
      if (parts.length) qs = '?' + parts.join('&');
    }
    var url = API + path + qs;
    if (cache[url]) return cache[url];
    var p = fetch(url, { headers: { Authorization: 'Bearer ' + KEY, Accept: 'application/json' }, credentials: 'omit' })
      .then(function (r) {
        if (r.status === 304) return null;
        return r.json().then(function (body) {
          if (!r.ok) throw new Error((body && (body.detail || body.title)) || ('HTTP ' + r.status));
          return body && body.data;
        });
      });
    cache[url] = p;
    return p;
  }
  function parse(r) {
    return r.json().then(function (body) {
      if (!r.ok) { var e = new Error((body && (body.detail || body.title)) || ('HTTP ' + r.status)); e.status = r.status; e.body = body; throw e; }
      return body && body.data;
    });
  }
  function post(path, body, headers) {
    var h = { Authorization: 'Bearer ' + KEY, 'Content-Type': 'application/json', Accept: 'application/json' };
    if (headers) { for (var k in headers) h[k] = headers[k]; }
    return fetch(API + path, { method: 'POST', headers: h, credentials: 'omit', body: JSON.stringify(body) }).then(parse);
  }
  function getFresh(path) {
    return fetch(API + path, { headers: { Authorization: 'Bearer ' + KEY, Accept: 'application/json' }, credentials: 'omit' }).then(parse);
  }
  function uuid() { return 'xxxxxxxxxxxx4xxxyxxxxxxxxxxxxxxx'.replace(/[xy]/g, function (c) { var r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16); }); }
  function fmtDate(iso) { try { return new Date(iso).toLocaleDateString(LANG === 'en' ? 'en-US' : 'es-PE', { year: 'numeric', month: 'long', day: 'numeric' }); } catch (e) { return String(iso); } }
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function money(amountMinor, currency) {
    if (amountMinor == null) return '';
    var sym = (currency || state.currency) === 'USD' ? 'US$ ' : 'S/ ';
    return sym + (amountMinor / 100).toLocaleString(LANG === 'en' ? 'en-US' : 'es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  var CYCLE = { monthly: 'mes', quarterly: 'trimestre', semiannual: 'semestre', annual: 'año', biennial: '2 años', triennial: '3 años', one_time: 'pago único' };
  function cycleLabel(c) { return CYCLE[c] || c || ''; }

  /* -------- captcha (RN 548): Turnstile / hCaptcha / reCAPTCHA, render explícito --------
     El sistema expone provider + site_key (def.captcha del formulario, o /status para el
     Libro). Sin proveedor no se dibuja nada y no se manda token (el backend no bloquea). */
  var CAPTCHA_SRC = {
    turnstile: 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit',
    hcaptcha: 'https://js.hcaptcha.com/1/api.js?render=explicit',
    recaptcha: 'https://www.google.com/recaptcha/api.js?render=explicit'
  };
  var captchaScriptP = {};
  function loadCaptchaScript(provider) {
    var src = CAPTCHA_SRC[provider];
    if (!src) return Promise.reject(new Error('captcha no soportado'));
    if (captchaScriptP[provider]) return captchaScriptP[provider];
    captchaScriptP[provider] = new Promise(function (resolve, reject) {
      var s = document.createElement('script'); s.src = src; s.async = true; s.defer = true;
      s.onload = function () { resolve(); };
      s.onerror = function () { reject(new Error('no se pudo cargar el captcha')); };
      document.head.appendChild(s);
    });
    return captchaScriptP[provider];
  }
  // Dibuja el desafío en 'holder' (ya insertado en el DOM) y devuelve un control { token, reset, active }.
  function mountCaptcha(holder, cfg) {
    var ctl = { token: null, active: false, reset: function () {} };
    if (!cfg || !cfg.provider || cfg.provider === 'none' || !cfg.site_key || !CAPTCHA_SRC[cfg.provider]) return ctl;
    ctl.active = true;
    loadCaptchaScript(cfg.provider).then(function () {
      try {
        var id;
        if (cfg.provider === 'turnstile' && window.turnstile) {
          id = window.turnstile.render(holder, { sitekey: cfg.site_key, callback: function (t) { ctl.token = t; },
            'error-callback': function () { ctl.token = null; }, 'expired-callback': function () { ctl.token = null; } });
          ctl.reset = function () { ctl.token = null; try { window.turnstile.reset(id); } catch (e) {} };
        } else if (cfg.provider === 'hcaptcha' && window.hcaptcha) {
          id = window.hcaptcha.render(holder, { sitekey: cfg.site_key, callback: function (t) { ctl.token = t; },
            'expired-callback': function () { ctl.token = null; } });
          ctl.reset = function () { ctl.token = null; try { window.hcaptcha.reset(id); } catch (e) {} };
        } else if (cfg.provider === 'recaptcha' && window.grecaptcha && window.grecaptcha.render) {
          id = window.grecaptcha.render(holder, { sitekey: cfg.site_key, callback: function (t) { ctl.token = t; },
            'expired-callback': function () { ctl.token = null; } });
          ctl.reset = function () { ctl.token = null; try { window.grecaptcha.reset(id); } catch (e) {} };
        }
      } catch (e) { if (window.console) console.warn('[hub-embed] captcha', e); }
    }).catch(function (e) { if (window.console) console.warn('[hub-embed] captcha', e); });
    return ctl;
  }

  var STYLE = [
    ':host{all:initial;display:block;font-family:var(--hub-fuente,system-ui,-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif);color:var(--hub-color-texto,#1f2430);line-height:1.5;box-sizing:border-box}',
    '*,*::before,*::after{box-sizing:border-box}',
    '.hub-grid{display:grid;gap:16px}',
    '.hub-card{border:1px solid rgba(0,0,0,.12);border-radius:var(--hub-radio,12px);padding:16px;background:#fff;display:flex;flex-direction:column;gap:8px}',
    '.hub-card.feat{border-color:var(--hub-color-primario,#2a6df4);box-shadow:0 0 0 2px var(--hub-color-primario,#2a6df4) inset}',
    '.hub-name{font-size:17px;font-weight:700;margin:0}',
    '.hub-tag{font-size:13px;opacity:.75;margin:0}',
    '.hub-price{font-size:24px;font-weight:800;margin:4px 0}',
    '.hub-price small{font-size:13px;font-weight:600;opacity:.7}',
    '.hub-list{list-style:none;margin:6px 0;padding:0;display:grid;gap:4px;font-size:14px}',
    '.hub-list li::before{content:"✓";color:var(--hub-color-primario,#2a6df4);font-weight:700;margin-right:6px}',
    '.hub-btn{display:inline-block;text-align:center;cursor:pointer;border:0;border-radius:8px;padding:10px 14px;font-weight:700;font-size:14px;background:var(--hub-color-primario,#2a6df4);color:#fff;text-decoration:none;margin-top:auto}',
    '.hub-btn.ghost{background:transparent;border:1px solid var(--hub-color-primario,#2a6df4);color:var(--hub-color-primario,#2a6df4)}',
    '.hub-field{display:grid;gap:4px;font-size:14px;margin-bottom:10px}',
    '.hub-field label{font-weight:600}',
    '.hub-input,.hub-select,.hub-textarea{width:100%;padding:9px 10px;border:1px solid rgba(0,0,0,.25);border-radius:8px;font:inherit;color:inherit;background:#fff}',
    '.hub-row{display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end}',
    '.hub-tbl{width:100%;border-collapse:collapse;font-size:14px}',
    '.hub-tbl th,.hub-tbl td{border-bottom:1px solid rgba(0,0,0,.1);padding:8px 10px;text-align:left}',
    '.hub-tbl th{font-weight:700}',
    '.hub-badge{display:inline-block;font-size:12px;font-weight:700;padding:2px 8px;border-radius:999px}',
    '.ok{background:rgba(22,160,90,.14);color:#127245}',
    '.no{background:rgba(214,69,69,.14);color:#a12a2a}',
    '.unk{background:rgba(0,0,0,.08);color:#555}',
    '.hub-msg{font-size:14px;opacity:.8;padding:8px 0}',
    '.hub-err{font-size:13px;color:#a12a2a;padding:8px 0}',
    '.hub-legal h1,.hub-legal h2,.hub-legal h3{line-height:1.25}',
    '.hub-legal{font-size:14px}',
    'dialog{border:0;border-radius:var(--hub-radio,12px);padding:0;width:min(560px,calc(100vw - 24px));max-height:calc(100vh - 24px);background:#fff;color:#1f2430;box-shadow:0 20px 60px rgba(0,0,0,.35)}',
    'dialog::backdrop{background:rgba(10,18,40,.6)}',
    '.hub-dlg{padding:20px}',
    '.hub-dlg-top{display:flex;justify-content:space-between;gap:12px;align-items:flex-start}',
    '.hub-x{border:0;background:transparent;font-size:24px;line-height:1;cursor:pointer;padding:6px 10px;color:inherit;border-radius:8px}',
    '.hub-two{display:grid;grid-template-columns:1fr 1fr;gap:0 12px}',
    '@media(max-width:480px){.hub-two{grid-template-columns:1fr}}',
    '.hub-check{display:flex;gap:8px;align-items:flex-start;font-size:14px;margin:6px 0}',
    '.hub-check input{margin-top:3px}',
    '.hub-total{display:flex;justify-content:space-between;gap:12px;font-weight:800;font-size:18px;border-top:1px solid rgba(0,0,0,.12);padding-top:10px;margin:10px 0}',
    '.hub-input[aria-invalid=true],.hub-select[aria-invalid=true]{border-color:#a12a2a}',
    '.hub-btn:focus-visible,.hub-x:focus-visible,.hub-input:focus-visible,.hub-select:focus-visible{outline:3px solid var(--hub-color-primario,#2a6df4);outline-offset:2px}',
    '.hub-btn[disabled]{opacity:.55;cursor:default}',
    '.hub-dlg .hub-err{padding:2px 0}',
    '.sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}'
  ].join('');

  function mount(div) {
    var root = div.shadowRoot || div.attachShadow({ mode: 'open' });
    root.innerHTML = '';
    var st = document.createElement('style'); st.textContent = STYLE; root.appendChild(st);
    var wrap = el('div'); root.appendChild(wrap);
    return wrap;
  }
  function loading(wrap, label) { wrap.appendChild(el('div', 'hub-msg', (label || 'Cargando') + '…')); }
  function fail(wrap, err) {
    wrap.innerHTML = '';
    var box = el('div', 'hub-err', 'No se pudo cargar esta sección.');
    wrap.appendChild(box);
    if (window.console) console.warn('[hub-embed]', err);
  }

  /* -------- bloques -------- */
  var RENDER = {
    planes: function (div, wrap) {
      loading(wrap, 'Cargando planes');
      api('/catalog/plans', { type: div.dataset.tipo, cycle: div.dataset.ciclo, currency: state.currency, featured: div.dataset.destacados, lang: LANG }).then(function (plans) {
        if (!plans) return;
        wrap.innerHTML = '';
        if (!plans.length) { wrap.appendChild(el('div', 'hub-msg', 'No hay planes disponibles.')); return; }
        var cols = Math.max(1, Math.min(4, parseInt(div.dataset.columnas, 10) || 3));
        var grid = el('div', 'hub-grid'); grid.style.gridTemplateColumns = 'repeat(' + cols + ',minmax(0,1fr))';
        plans.forEach(function (p) { grid.appendChild(planCard(p, div.dataset.ciclo)); });
        wrap.appendChild(grid);
      }).catch(function (e) { fail(wrap, e); });
    },
    plan: function (div, wrap) {
      if (!div.dataset.id) { fail(wrap, 'falta data-id'); return; }
      loading(wrap, 'Cargando plan');
      api('/catalog/plans/' + encodeURIComponent(div.dataset.id), { currency: state.currency, lang: LANG }).then(function (p) {
        if (!p) return; wrap.innerHTML = ''; wrap.appendChild(planCard(p, null));
      }).catch(function (e) { fail(wrap, e); });
    },
    comparador: function (div, wrap) {
      if (!div.dataset.tipo) { fail(wrap, 'falta data-tipo'); return; }
      loading(wrap, 'Cargando comparador');
      api('/catalog/compare', { type: div.dataset.tipo, cycle: div.dataset.ciclo, currency: state.currency, lang: LANG }).then(function (d) {
        if (!d) return; wrap.innerHTML = '';
        var tbl = el('table', 'hub-tbl'); var thead = el('thead'); var htr = el('tr'); htr.appendChild(el('th', null, ''));
        d.plans.forEach(function (p) { htr.appendChild(el('th', null, p.name)); });
        thead.appendChild(htr); tbl.appendChild(thead);
        var pr = el('tr'); pr.appendChild(el('th', null, 'Precio'));
        d.plans.forEach(function (p) { pr.appendChild(el('td', null, money(p.price.amount_minor, p.price.currency))); });
        var tb = el('tbody'); tb.appendChild(pr);
        (d.features || []).forEach(function (f) {
          var tr = el('tr'); tr.appendChild(el('th', null, f));
          d.plans.forEach(function (p) { var v = p.limits && p.limits[f]; tr.appendChild(el('td', null, v == null ? '—' : (v === true ? '✓' : v === false ? '—' : String(v)))); });
          tb.appendChild(tr);
        });
        tbl.appendChild(tb); wrap.appendChild(tbl);
      }).catch(function (e) { fail(wrap, e); });
    },
    dominios: function (div, wrap) {
      loading(wrap, 'Cargando precios');
      api('/catalog/domain-prices', { tlds: div.dataset.tlds, currency: state.currency }).then(function (rows) {
        if (!rows) return; wrap.innerHTML = '';
        if (!rows.length) { wrap.appendChild(el('div', 'hub-msg', 'No hay extensiones disponibles.')); return; }
        var tbl = el('table', 'hub-tbl'); var thead = el('thead'); var htr = el('tr');
        ['Extensión', 'Registro', 'Renovación', 'Transferencia'].forEach(function (h) { htr.appendChild(el('th', null, h)); });
        thead.appendChild(htr); tbl.appendChild(thead); var tb = el('tbody');
        rows.forEach(function (r) {
          var tr = el('tr');
          tr.appendChild(el('td', null, r.name || ('.' + r.tld)));
          tr.appendChild(el('td', null, money(r.register_total_minor, r.currency)));
          tr.appendChild(el('td', null, r.renew_total_minor != null ? money(r.renew_total_minor, r.currency) : '—'));
          tr.appendChild(el('td', null, r.transfer_total_minor != null ? money(r.transfer_total_minor, r.currency) : '—'));
          tb.appendChild(tr);
        });
        tbl.appendChild(tb); wrap.appendChild(tbl);
      }).catch(function (e) { fail(wrap, e); });
    },
    'buscar-dominio': function (div, wrap) {
      wrap.innerHTML = '';
      var form = el('form'); var row = el('div', 'hub-row');
      var fld = el('div', 'hub-field'); fld.style.flex = '1 1 220px';
      var lab = el('label', null, 'Busca tu dominio'); lab.setAttribute('for', 'hub-dom'); fld.appendChild(lab);
      var input = el('input', 'hub-input'); input.id = 'hub-dom'; input.placeholder = 'miempresa'; input.autocomplete = 'off'; fld.appendChild(input);
      row.appendChild(fld);
      var btn = el('button', 'hub-btn', 'Buscar'); btn.type = 'submit'; row.appendChild(btn);
      form.appendChild(row); wrap.appendChild(form);
      var out = el('div'); out.style.marginTop = '10px'; wrap.appendChild(out);
      form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var name = input.value.trim().toLowerCase().replace(/[^a-z0-9-]/g, '');
        if (!name) { input.focus(); return; }
        out.innerHTML = ''; out.appendChild(el('div', 'hub-msg', 'Consultando…'));
        fetch(API + '/domains/availability?name=' + encodeURIComponent(name) + (div.dataset.tlds ? '&tlds=' + encodeURIComponent(div.dataset.tlds) : '') + '&currency=' + state.currency, { headers: { Authorization: 'Bearer ' + KEY, Accept: 'application/json' }, credentials: 'omit' })
          .then(function (r) { return r.json().then(function (b) { if (!r.ok) throw new Error((b && (b.detail || b.title)) || ('HTTP ' + r.status)); return b.data; }); })
          .then(function (d) {
            out.innerHTML = '';
            var ul = el('ul', 'hub-list'); ul.style.listStyle = 'none';
            d.results.forEach(function (res) {
              var li = el('li'); li.style.display = 'flex'; li.style.gap = '8px'; li.style.alignItems = 'center'; li.style.padding = '6px 0';
              li.appendChild(el('b', null, res.domain));
              var badge = res.status === 'available' ? el('span', 'hub-badge ok', 'Disponible') : res.status === 'registered' ? el('span', 'hub-badge no', 'Ocupado') : el('span', 'hub-badge unk', 'Sin datos');
              li.appendChild(badge);
              if (res.status === 'available' && res.register_total_minor != null) { li.appendChild(el('span', null, money(res.register_total_minor, res.currency) + ' /año' + (res.tax_included ? ' con IGV' : ''))); }
              ul.appendChild(li);
            });
            out.appendChild(ul);
          }).catch(function (e) { out.innerHTML = ''; out.appendChild(el('div', 'hub-err', 'No se pudo consultar la disponibilidad.')); if (window.console) console.warn('[hub-embed]', e); });
      });
    },
    whois: function (div, wrap) {
      wrap.innerHTML = '';
      var uid = 'hub-who-' + Math.random().toString(36).slice(2, 8);
      var form = el('form'); var row = el('div', 'hub-row');
      var fld = el('div', 'hub-field'); fld.style.flex = '1 1 220px';
      var lab = el('label', null, div.dataset.titulo || 'Busca tu dominio'); lab.setAttribute('for', uid); fld.appendChild(lab);
      var input = el('input', 'hub-input'); input.id = uid; input.placeholder = 'miempresa o miempresa.pe'; input.autocomplete = 'off'; fld.appendChild(input);
      row.appendChild(fld);
      var btn = el('button', 'hub-btn', 'Buscar'); btn.type = 'submit'; row.appendChild(btn);
      form.appendChild(row); wrap.appendChild(form);
      var out = el('div'); out.style.marginTop = '10px'; out.setAttribute('aria-live', 'polite'); wrap.appendChild(out);
      // Adquirir: página de compra o contacto de la propia web (data-comprar). Sin ella se compra aquí mismo si el sistema lo permite; si no, no hay botón.
      var buyBase = null;
      try { if (div.dataset.comprar) { var u = new URL(div.dataset.comprar, window.location.href); if (/^https?:$/.test(u.protocol)) buyBase = u; } } catch (e) { buyBase = null; }
      function buy(domain) { var u = new URL(buyBase.href); u.searchParams.set('dominio', domain); var a = el('a', 'hub-btn', 'Adquirir dominio'); a.href = u.href; a.setAttribute('aria-label', 'Adquirir dominio ' + domain); return a; }
      function line(domain, status, price, whois) {
        var li = el('li'); li.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px 12px;align-items:center;padding:8px 0';
        li.appendChild(el('b', null, domain));
        li.appendChild(status === 'available' ? el('span', 'hub-badge ok', 'Disponible') : status === 'registered' || status === 'reserved' ? el('span', 'hub-badge no', status === 'reserved' ? 'Reservado' : 'Ocupado') : el('span', 'hub-badge unk', status === 'unsupported' ? 'Extensión no vendida' : 'No pudimos verificar'));
        if (status === 'available') { if (price) li.appendChild(el('span', null, money(price.total_minor, price.currency) + ' /año' + (price.tax_included ? ' con IGV' : ''))); if (buyBase) li.appendChild(buy(domain)); else if (shop.domains_enabled) li.appendChild(domainButton(domain)); }
        var day = function (v) { var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v || ''); return m ? m[3] + '/' + m[2] + '/' + m[1] : ''; };
        var facts = whois ? [['Registrador', whois.registrar], ['Registrado', day(whois.created_at)], ['Vence', day(whois.expires_at)], ['DNS', (whois.nameservers || []).join(', ')]].filter(function (f) { return f[1]; }) : [];
        if (facts.length) {
          var d = el('details'); d.style.flexBasis = '100%'; d.appendChild(el('summary', null, 'Ver datos públicos del dominio'));
          facts.forEach(function (f) { var p = el('div', 'hub-tag'); p.appendChild(el('b', null, f[0] + ': ')); p.appendChild(document.createTextNode(f[1])); d.appendChild(p); });
          li.appendChild(d);
        }
        return li;
      }
      form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var name = input.value.trim(); if (!name) { input.focus(); return; }
        btn.disabled = true; out.innerHTML = ''; out.appendChild(el('div', 'hub-msg', 'Consultando…'));
        fetch(API + '/whois?domain=' + encodeURIComponent(name) + (div.dataset.tlds ? '&tlds=' + encodeURIComponent(div.dataset.tlds) : '') + (div.dataset.sugerencias === 'no' ? '&suggestions=0' : '') + (div.dataset.mostrarWhois === 'no' ? '&whois=0' : '') + '&currency=' + state.currency, { headers: { Authorization: 'Bearer ' + KEY, Accept: 'application/json' }, credentials: 'omit' })
          .then(function (r) { return r.json().then(function (b) { if (!r.ok) { var e = new Error((b && (b.detail || b.title)) || ('HTTP ' + r.status)); e.shown = r.status < 500; throw e; } return b.data; }); })
          .then(function (d) {
            btn.disabled = false; out.innerHTML = '';
            var ul = el('ul', 'hub-list'); ul.style.listStyle = 'none';
            d.results.forEach(function (r) { ul.appendChild(line(r.domain, r.status, r.prices && r.prices.register, r.whois)); });
            out.appendChild(ul);
            if (d.suggestions.length) {
              out.appendChild(el('p', 'hub-tag', 'También están libres:'));
              var more = el('ul', 'hub-list'); more.style.listStyle = 'none';
              d.suggestions.forEach(function (s) { more.appendChild(line(s.domain, 'available', s.register_price, null)); });
              out.appendChild(more);
            }
          }).catch(function (e) { btn.disabled = false; out.innerHTML = ''; out.appendChild(el('div', 'hub-err', e.shown ? e.message : 'No se pudo consultar ahora. Intenta de nuevo en unos minutos.')); if (window.console) console.warn('[hub-embed]', e); });
      });
    },
    contacto: function (div, wrap) {
      loading(wrap, 'Cargando contacto');
      api('/contact', {}).then(function (rows) {
        if (!rows) return; wrap.innerHTML = '';
        if (!rows.length) { wrap.appendChild(el('div', 'hub-msg', 'Sin datos de contacto.')); return; }
        var ul = el('ul', 'hub-list'); ul.style.listStyle = 'none';
        rows.forEach(function (r) {
          var li = el('li'); var lbl = (r.label && (r.label[LANG] || r.label.es)) || r.kind;
          var b = el('b', null, lbl + ': '); li.appendChild(b); li.appendChild(document.createTextNode(r.value)); ul.appendChild(li);
        });
        wrap.appendChild(ul);
      }).catch(function (e) { fail(wrap, e); });
    },
    'documento-legal': function (div, wrap) {
      var slug = div.dataset.slug || div.dataset.tipo;
      if (!slug) { fail(wrap, 'falta data-slug o data-tipo'); return; }
      loading(wrap, 'Cargando documento');
      api('/legal-documents/' + encodeURIComponent(slug), { lang: LANG }).then(function (d) {
        if (!d) return; wrap.innerHTML = '';
        wrap.appendChild(el('h2', 'hub-name', d.title));
        if (d.version_label) wrap.appendChild(el('p', 'hub-tag', d.version_label));
        var body = el('div', 'hub-legal');
        body.innerHTML = d.body || ''; // el sistema entrega el cuerpo ya saneado (RN-WCN-020)
        wrap.appendChild(body);
      }).catch(function (e) { fail(wrap, e); });
    },
    formulario: function (div, wrap) {
      var code = div.dataset.codigo || div.dataset.code;
      if (!code) { fail(wrap, 'falta data-codigo'); return; }
      loading(wrap, 'Cargando formulario');
      api('/forms/' + encodeURIComponent(code), { lang: LANG }).then(function (def) {
        if (!def) return; wrap.innerHTML = '';
        var form = el('form');
        (def.fields || []).forEach(function (f) {
          var fld = el('div', 'hub-field');
          var id = 'hub-f-' + f.key;
          var lab = el('label', null, f.label || f.key); lab.setAttribute('for', id); if (f.required) lab.appendChild(el('span', null, ' *'));
          fld.appendChild(lab);
          var input;
          if (f.type === 'textarea') { input = el('textarea', 'hub-textarea'); input.rows = 4; }
          else if (f.type === 'select') { input = el('select', 'hub-select'); (f.options || []).forEach(function (o) { var op = el('option', null, o.label || o.value); op.value = o.value; input.appendChild(op); }); }
          else { input = el('input', 'hub-input'); input.type = f.type === 'email' ? 'email' : f.type === 'tel' ? 'tel' : 'text'; }
          input.id = id; input.name = f.key; if (f.required) input.required = true;
          if (f.help_text) { var h = el('small', 'hub-tag', f.help_text); fld.appendChild(input); fld.appendChild(h); }
          else fld.appendChild(input);
          form.appendChild(fld);
        });
        if (def.consent && def.consent.required) {
          var cf = el('div', 'hub-field'); var cl = el('label'); cl.style.display = 'flex'; cl.style.gap = '8px';
          var cb = el('input'); cb.type = 'checkbox'; cb.required = true; cb.name = '_consent'; cl.appendChild(cb);
          cl.appendChild(document.createTextNode(def.consent.text || 'Acepto el tratamiento de mis datos.')); cf.appendChild(cl); form.appendChild(cf);
        }
        var capHolder = el('div', 'hub-field'); form.appendChild(capHolder);
        var cap = mountCaptcha(capHolder, def.captcha);
        var btn = el('button', 'hub-btn', 'Enviar'); btn.type = 'submit'; form.appendChild(btn);
        var note = el('div', 'hub-msg'); form.appendChild(note);
        form.addEventListener('submit', function (ev) {
          ev.preventDefault();
          if (cap.active && !cap.token) { note.className = 'hub-err'; note.textContent = 'Por favor completa la verificación de seguridad.'; return; }
          var payload = {}; (def.fields || []).forEach(function (f) { var i = form.querySelector('[name="' + f.key + '"]'); if (i) payload[f.key] = i.value; });
          if (def.consent && def.consent.required) payload.consent = !!form.querySelector('[name="_consent"]').checked;
          if (cap.token) payload.captcha_token = cap.token;
          btn.disabled = true; note.className = 'hub-msg'; note.textContent = 'Enviando…';
          fetch(API + '/forms/' + encodeURIComponent(code) + '/submissions', { method: 'POST', headers: { Authorization: 'Bearer ' + KEY, Accept: 'application/json', 'Content-Type': 'application/json' }, credentials: 'omit', body: JSON.stringify(payload) })
            .then(function (r) { return r.json().then(function (b) { return { ok: r.ok, b: b }; }); })
            .then(function (res) {
              btn.disabled = false;
              cap.reset();
              if (res.ok) { form.reset(); note.className = 'hub-msg'; note.textContent = def.success_message || '¡Gracias! Hemos recibido tu mensaje.'; }
              else { note.className = 'hub-err'; note.textContent = (res.b && (res.b.detail || res.b.title)) || 'No se pudo enviar el formulario.'; }
            }).catch(function (e) { btn.disabled = false; cap.reset(); note.className = 'hub-err'; note.textContent = 'No se pudo enviar el formulario.'; if (window.console) console.warn('[hub-embed]', e); });
        });
        wrap.appendChild(form);
      }).catch(function (e) { fail(wrap, e); });
    },
    'boton-contratar': function (div, wrap) {
      wrap.innerHTML = '';
      var plan = div.dataset.plan || div.dataset.id || '';
      if (!plan) { fail(wrap, 'falta data-plan'); return; }
      if (shop.enabled) wrap.appendChild(buyButton(plan, '', div.dataset.texto));
    },
    moneda: function (div, wrap) {
      wrap.innerHTML = '';
      var sel = el('select', 'hub-select'); sel.style.width = 'auto';
      [['PEN', 'Soles (S/)'], ['USD', 'Dólares (US$)']].forEach(function (o) { var op = el('option', null, o[1]); op.value = o[0]; if (o[0] === state.currency) op.selected = true; sel.appendChild(op); });
      sel.setAttribute('aria-label', 'Moneda');
      sel.addEventListener('change', function () { state.currency = sel.value === 'USD' ? 'USD' : 'PEN'; cache = {}; renderAll(); });
      wrap.appendChild(sel);
    },
    servidores: function (div, wrap) {
      loading(wrap, 'Cargando servidores');
      api('/catalog/servers', { tipo: div.dataset.tipo, ids: div.dataset.ids, cycle: div.dataset.ciclo, currency: state.currency, lang: LANG }).then(function (rows) {
        if (!rows) return; wrap.innerHTML = '';
        if (!rows.length) { wrap.appendChild(el('div', 'hub-msg', 'No hay servidores disponibles.')); return; }
        var cols = Math.max(1, Math.min(4, parseInt(div.dataset.columnas, 10) || 3));
        var grid = el('div', 'hub-grid'); grid.style.gridTemplateColumns = 'repeat(' + cols + ',minmax(0,1fr))';
        rows.forEach(function (s) { grid.appendChild(serverCard(s)); });
        wrap.appendChild(grid);
      }).catch(function (e) { fail(wrap, e); });
    },
    paquete: function (div, wrap) {
      if (!div.dataset.id) { fail(wrap, 'falta data-id'); return; }
      loading(wrap, 'Cargando paquete');
      api('/catalog/bundles/' + encodeURIComponent(div.dataset.id), { currency: state.currency, lang: LANG }).then(function (b) {
        if (!b) return; wrap.innerHTML = '';
        var card = el('div', 'hub-card' + (b.featured ? ' feat' : ''));
        card.appendChild(el('h3', 'hub-name', b.name));
        if (b.tagline) card.appendChild(el('p', 'hub-tag', b.tagline));
        var price = el('div', 'hub-price'); price.appendChild(document.createTextNode(money(b.price.amount_minor, b.price.currency)));
        var cyc = cycleLabel(b.cycle); if (cyc) price.appendChild(el('small', null, ' / ' + cyc));
        card.appendChild(price);
        if (b.items && b.items.length) {
          card.appendChild(el('p', 'hub-tag', 'Incluye:'));
          var ul = el('ul', 'hub-list');
          b.items.forEach(function (it) { var q = it.quantity && it.quantity !== 1 ? (it.quantity + '× ') : ''; ul.appendChild(el('li', null, q + it.name)); });
          card.appendChild(ul);
        }
        if (b.sellable_online && shop.enabled) card.appendChild(buyButton(b.id, b.name, div.dataset.texto));
        wrap.appendChild(card);
      }).catch(function (e) { fail(wrap, e); });
    },
    estado: function (div, wrap) {
      loading(wrap, 'Cargando estado');
      api('/status', {}).then(function (d) {
        if (!d) return; wrap.innerHTML = '';
        var map = { operational: ['ok', 'Todos los servicios operativos'], minor: ['unk', 'Incidencia menor en curso'], major: ['no', 'Incidencia mayor en curso'] };
        var st = map[d.status] || map.operational;
        var head = el('div'); head.style.marginBottom = '10px';
        head.appendChild(el('span', 'hub-badge ' + st[0], st[1]));
        wrap.appendChild(head);
        if (!d.incidents || !d.incidents.length) { wrap.appendChild(el('div', 'hub-msg', 'Sin incidencias reportadas.')); return; }
        var ul = el('ul', 'hub-list'); ul.style.listStyle = 'none';
        d.incidents.forEach(function (i) {
          var li = el('li'); li.style.padding = '8px 0';
          li.appendChild(el('b', null, i.title));
          var badge = i.state === 'resolved' ? el('span', 'hub-badge ok', 'Resuelto') : el('span', 'hub-badge no', i.state === 'monitoring' ? 'En observación' : 'Abierto');
          badge.style.marginLeft = '8px'; li.appendChild(badge);
          if (i.summary) li.appendChild(el('p', 'hub-tag', i.summary));
          ul.appendChild(li);
        });
        wrap.appendChild(ul);
      }).catch(function (e) { fail(wrap, e); });
    },
    promocion: function (div, wrap) {
      loading(wrap, 'Cargando promociones');
      api('/catalog/promotions', {}).then(function (rows) {
        if (!rows) return; wrap.innerHTML = '';
        if (!rows.length) { wrap.appendChild(el('div', 'hub-msg', 'No hay promociones vigentes.')); return; }
        var cols = Math.max(1, Math.min(4, parseInt(div.dataset.columnas, 10) || 2));
        var grid = el('div', 'hub-grid'); grid.style.gridTemplateColumns = 'repeat(' + cols + ',minmax(0,1fr))';
        rows.forEach(function (p) { grid.appendChild(promoCard(p)); });
        wrap.appendChild(grid);
      }).catch(function (e) { fail(wrap, e); });
    },
    'libro-reclamaciones': function (div, wrap) {
      wrap.innerHTML = '';
      function field(labelText, control, hint) {
        var f = el('div', 'hub-field'); var id = 'f' + Math.random().toString(36).slice(2, 8); control.id = id;
        var lab = el('label', null, labelText); lab.setAttribute('for', id); f.appendChild(lab); f.appendChild(control);
        if (hint) f.appendChild(el('small', 'hub-tag', hint)); return f;
      }
      function input(name, type) { var i = el('input', 'hub-input'); i.name = name; i.type = type || 'text'; return i; }
      function select(name, opts) { var s = el('select', 'hub-select'); s.name = name; opts.forEach(function (o) { var op = el('option', null, o[1]); op.value = o[0]; s.appendChild(op); }); return s; }
      function area(name) { var t = el('textarea', 'hub-textarea'); t.name = name; t.rows = 4; return t; }

      var form = el('form'); form.setAttribute('novalidate', 'novalidate');
      var typeSel = select('complaint_type', [['claim', 'Reclamo (disconformidad con el servicio)'], ['grievance', 'Queja (malestar con la atención)']]);
      var docSel = select('consumer_document_type', [['dni', 'DNI'], ['ce', 'Carné de extranjería'], ['passport', 'Pasaporte'], ['ruc', 'RUC']]);
      var name = input('consumer_name'), docNum = input('consumer_document_number'), email = input('consumer_email', 'email');
      var phone = input('consumer_phone', 'tel'), address = input('consumer_address');
      var minor = input('is_minor', 'checkbox'), guardian = input('guardian_name');
      var serviceDesc = input('service_description'), detail = area('detail'), reqText = area('consumer_request');
      var amount = input('amount', 'number'); amount.min = '0'; amount.step = '0.01';
      var currency = select('currency', [['PEN', 'Soles (S/)'], ['USD', 'Dólares (US$)']]);
      var hp = input('website'); hp.className = 'sr'; hp.tabIndex = -1; hp.setAttribute('autocomplete', 'off'); hp.setAttribute('aria-hidden', 'true');

      form.appendChild(field('Tipo', typeSel));
      form.appendChild(field('Nombre completo', name));
      var r1 = el('div', 'hub-row'); r1.appendChild(field('Tipo de documento', docSel)); r1.appendChild(field('Número de documento', docNum)); form.appendChild(r1);
      var r2 = el('div', 'hub-row'); r2.appendChild(field('Correo electrónico', email)); r2.appendChild(field('Teléfono (opcional)', phone)); form.appendChild(r2);
      form.appendChild(field('Dirección', address));
      var mf = el('div', 'hub-field'); var ml = el('label'); ml.style.display = 'flex'; ml.style.gap = '8px'; ml.style.alignItems = 'center'; ml.style.fontWeight = '400';
      minor.style.width = 'auto'; minor.style.flex = 'none'; ml.appendChild(minor); ml.appendChild(document.createTextNode('El consumidor es menor de edad')); mf.appendChild(ml); form.appendChild(mf);
      var gf = field('Nombre del padre, madre o representante', guardian); gf.style.display = 'none'; form.appendChild(gf);
      minor.addEventListener('change', function () { gf.style.display = minor.checked ? '' : 'none'; });
      form.appendChild(field('Servicio contratado', serviceDesc));
      var r3 = el('div', 'hub-row'); r3.appendChild(field('Monto reclamado (opcional)', amount)); r3.appendChild(field('Moneda', currency)); form.appendChild(r3);
      form.appendChild(field('Detalle de lo ocurrido', detail));
      form.appendChild(field('Lo que pides', reqText));
      form.appendChild(hp);
      form.appendChild(el('p', 'hub-tag', 'Tus datos se usan solo para atender tu solicitud (Ley 29733).'));
      var capHolder = el('div', 'hub-field'); form.appendChild(capHolder);
      var cap = { active: false, token: null, reset: function () {} };
      api('/status').then(function (st) { cap = mountCaptcha(capHolder, st && st.captcha); }).catch(function () {});
      var submit = el('button', 'hub-btn', 'Enviar'); submit.type = 'submit'; form.appendChild(submit);
      var msg = el('div'); form.appendChild(msg);

      function showErrors(e) {
        msg.innerHTML = ''; var errs = e && e.body && e.body.errors;
        if (errs) { for (var k in errs) { (errs[k] || []).forEach(function (m) { msg.appendChild(el('div', 'hub-err', m)); }); } }
        else msg.appendChild(el('div', 'hub-err', (e && e.message) || 'No se pudo enviar la solicitud.'));
      }

      form.addEventListener('submit', function (ev) {
        ev.preventDefault(); msg.innerHTML = '';
        if (cap.active && !cap.token) { msg.appendChild(el('div', 'hub-err', 'Por favor completa la verificación de seguridad.')); return; }
        var body = {
          complaint_type: typeSel.value, consumer_name: name.value.trim(), consumer_document_type: docSel.value,
          consumer_document_number: docNum.value.trim(), consumer_email: email.value.trim(), consumer_phone: phone.value.trim() || null,
          consumer_address: address.value.trim(), is_minor: minor.checked, guardian_name: minor.checked ? guardian.value.trim() : null,
          service_description: serviceDesc.value.trim(), detail: detail.value.trim(), consumer_request: reqText.value.trim(), website: hp.value
        };
        var amt = parseFloat(amount.value);
        if (!isNaN(amt) && amt > 0) { body.amount_minor = Math.round(amt * 100); body.currency = currency.value; }
        if (cap.token) body.captcha_token = cap.token;
        submit.disabled = true; submit.textContent = 'Enviando…';
        post('/complaints', body, { 'Idempotency-Key': uuid() }).then(function (d) {
          wrap.innerHTML = '';
          var card = el('div', 'hub-card feat');
          card.appendChild(el('h3', 'hub-name', 'Constancia ' + d.code));
          card.appendChild(el('p', null, d.message || 'Hemos recibido tu solicitud.'));
          if (d.due_at) card.appendChild(el('small', 'hub-tag', 'Plazo de respuesta: ' + fmtDate(d.due_at)));
        }).catch(function (e) { submit.disabled = false; submit.textContent = 'Enviar'; cap.reset(); showErrors(e); });
      });
      wrap.appendChild(form);

      var sep = el('div'); sep.style.margin = '18px 0 8px'; sep.style.borderTop = '1px solid rgba(0,0,0,.12)'; wrap.appendChild(sep);
      var q = el('div'); q.appendChild(el('p', 'hub-tag', '¿Ya tienes una constancia? Consulta su estado:'));
      var qrow = el('div', 'hub-row'); var qin = input('code'); qin.placeholder = 'Código de la constancia';
      var qf = el('div', 'hub-field'); qf.style.flex = '1'; qf.style.marginBottom = '0'; qf.appendChild(qin);
      var qbtn = el('button', 'hub-btn ghost', 'Consultar'); qbtn.type = 'button';
      qrow.appendChild(qf); qrow.appendChild(qbtn); q.appendChild(qrow);
      var qout = el('div'); qout.style.marginTop = '8px'; q.appendChild(qout); wrap.appendChild(q);
      qbtn.addEventListener('click', function () {
        var code = qin.value.trim(); qout.innerHTML = ''; if (!code) return; qbtn.disabled = true;
        getFresh('/complaints/' + encodeURIComponent(code)).then(function (d) {
          qbtn.disabled = false;
          var map = { received: ['unk', 'Recibida'], in_progress: ['unk', 'En proceso'], answered: ['ok', 'Respondida'], closed: ['ok', 'Cerrada'] };
          var s = map[d.status] || ['unk', d.status];
          qout.appendChild(el('span', 'hub-badge ' + s[0], s[1]));
          if (d.due_at) qout.appendChild(el('small', 'hub-tag', ' · Plazo: ' + fmtDate(d.due_at)));
        }).catch(function (e) {
          qbtn.disabled = false;
          qout.appendChild(el('div', 'hub-err', e && e.status === 404 ? 'No encontramos esa constancia.' : 'No se pudo consultar el estado.'));
        });
      });
    }
  };

  function planCard(p, cycleOverride) {
    var card = el('div', 'hub-card' + (p.featured ? ' feat' : ''));
    card.appendChild(el('h3', 'hub-name', p.name));
    if (p.tagline) card.appendChild(el('p', 'hub-tag', p.tagline));
    var price = el('div', 'hub-price'); price.appendChild(document.createTextNode(money(p.price.amount_minor, p.price.currency)));
    var cyc = cycleLabel(cycleOverride || p.cycle); if (cyc) { var sm = el('small', null, ' / ' + cyc); price.appendChild(sm); }
    card.appendChild(price);
    if (p.highlights && p.highlights.length) {
      var ul = el('ul', 'hub-list');
      p.highlights.forEach(function (h) { ul.appendChild(el('li', null, typeof h === 'string' ? h : (h && (h[LANG] || h.es)) || '')); });
      card.appendChild(ul);
    }
    if (p.sellable_online && shop.enabled) card.appendChild(buyButton(p.id, p.name));
    return card;
  }

  function serverCard(s) {
    var card = el('div', 'hub-card' + (s.featured ? ' feat' : ''));
    card.appendChild(el('h3', 'hub-name', s.name));
    if (s.tagline) card.appendChild(el('p', 'hub-tag', s.tagline));
    var price = el('div', 'hub-price'); price.appendChild(document.createTextNode(money(s.price.amount_minor, s.price.currency)));
    var cyc = cycleLabel(s.cycle); if (cyc) price.appendChild(el('small', null, ' / ' + cyc));
    card.appendChild(price);
    var sp = s.specs || {};
    var ul = el('ul', 'hub-list');
    if (sp.vcpu) ul.appendChild(el('li', null, sp.vcpu + ' vCPU'));
    if (sp.ram_mb) ul.appendChild(el('li', null, (sp.ram_mb >= 1024 ? (sp.ram_mb / 1024) + ' GB' : sp.ram_mb + ' MB') + ' RAM'));
    if (sp.disk_gb) ul.appendChild(el('li', null, sp.disk_gb + ' GB ' + (sp.disk_type ? String(sp.disk_type).toUpperCase() : 'disco')));
    if (sp.transfer_gb) ul.appendChild(el('li', null, sp.transfer_gb + ' GB de tráfico'));
    if (sp.location) ul.appendChild(el('li', null, sp.location));
    if (sp.is_managed) ul.appendChild(el('li', null, 'Administrado'));
    card.appendChild(ul);
    if (s.sellable_online && shop.enabled) card.appendChild(buyButton(s.id, s.name));
    return card;
  }

  function promoCard(p) {
    var card = el('div', 'hub-card feat');
    var disc = p.discount_type === 'percent'
      ? (Number(p.discount_percent) + '% de descuento')
      : (p.discount_minor != null ? money(p.discount_minor, p.currency || 'PEN') + ' de descuento' : 'Promoción');
    var price = el('div', 'hub-price'); price.appendChild(document.createTextNode(disc));
    card.appendChild(price);
    if (p.description) card.appendChild(el('p', 'hub-tag', p.description));
    var code = el('div'); code.style.margin = '8px 0';
    code.appendChild(el('span', 'hub-badge ok', 'Código: ' + p.code));
    card.appendChild(code);
    if (p.product_name) card.appendChild(el('small', 'hub-tag', 'Aplica a ' + p.product_name));
    if (p.valid_until) card.appendChild(el('small', 'hub-tag', 'Válido hasta ' + p.valid_until));
    return card;
  }

  /* -------- compra en línea (RN-WCN-026) -------- */
  function buyButton(plan, name, text) {
    var b = el('button', 'hub-btn', text || 'Contratar'); b.type = 'button';
    if (name) b.setAttribute('aria-label', (text || 'Contratar') + ' ' + name);
    b.addEventListener('click', function () { openPlan(plan); });
    return b;
  }
  function domainButton(domain) {
    var b = el('button', 'hub-btn', 'Adquirir dominio'); b.type = 'button'; b.setAttribute('aria-label', 'Adquirir dominio ' + domain);
    b.addEventListener('click', function () { openDomain(domain); });
    return b;
  }
  function openDialog(title) {
    var host = document.createElement('div'); document.body.appendChild(host);
    var root = host.attachShadow({ mode: 'open' });
    var st = document.createElement('style'); st.textContent = STYLE; root.appendChild(st);
    var dlg = el('dialog'); var box = el('div', 'hub-dlg'); dlg.appendChild(box); root.appendChild(dlg);
    var top = el('div', 'hub-dlg-top'); var h = el('h2', 'hub-name', title); h.id = 'hub-dlg-t'; dlg.setAttribute('aria-labelledby', 'hub-dlg-t');
    var x = el('button', 'hub-x', '×'); x.type = 'button'; x.setAttribute('aria-label', 'Cerrar'); x.addEventListener('click', function () { dlg.close(); });
    top.appendChild(h); top.appendChild(x); box.appendChild(top);
    var body = el('div'); box.appendChild(body);
    dlg.addEventListener('close', function () { host.remove(); });
    dlg.showModal();
    return { body: body, title: h, close: function () { dlg.close(); } };
  }
  var DOCS = [['dni', 'DNI'], ['ruc', 'RUC'], ['ce', 'Carné de extranjería'], ['passport', 'Pasaporte'], ['foreign_tax_id', 'Documento de otro país']];
  /** Formulario común: campos con su error debajo, condiciones y botón de pago. */
  function buyForm(submitText) {
    var form = el('form'); form.setAttribute('novalidate', 'novalidate'); form.style.marginTop = '12px';
    var ctl = {}; var errs = {};
    function add(parent, name, label, o) {
      o = o || {};
      var f = el('div', 'hub-field'); var id = 'hub-b-' + name; var lab = el('label', null, label); lab.setAttribute('for', id);
      var c;
      if (o.options) { c = el('select', 'hub-select'); o.options.forEach(function (x) { var op = el('option', null, x[1]); op.value = x[0]; c.appendChild(op); }); }
      else { c = el('input', 'hub-input'); c.type = o.type || 'text'; if (o.max) c.maxLength = o.max; if (o.placeholder) c.placeholder = o.placeholder; if (o.auto) c.autocomplete = o.auto; }
      if (o.value) c.value = o.value;
      c.id = id; c.name = name; if (!o.optional) c.required = true;
      var e = el('div', 'hub-err'); e.id = id + '-e'; c.setAttribute('aria-describedby', e.id);
      f.appendChild(lab); f.appendChild(c); if (o.hint) f.appendChild(el('small', 'hub-tag', o.hint)); f.appendChild(e);
      parent.appendChild(f); ctl[name] = c; errs[name] = e; return f;
    }
    function two() { var d = el('div', 'hub-two'); form.appendChild(d); return d; }
    var end = el('div'); var general = el('div', 'hub-err'); general.setAttribute('role', 'alert');
    var tl = el('label', 'hub-check'); var terms = el('input'); terms.type = 'checkbox'; tl.appendChild(terms);
    var tx = el('span', null, 'Acepto las '); var ta = el('a', null, 'condiciones'); ta.href = TERMS; ta.target = '_blank'; ta.rel = 'noopener'; tx.appendChild(ta); tl.appendChild(tx);
    ctl.accept_terms = terms; errs.accept_terms = el('div', 'hub-err');
    var pay = el('button', 'hub-btn', submitText); pay.type = 'submit'; pay.style.width = '100%';
    end.appendChild(tl); end.appendChild(errs.accept_terms); end.appendChild(general); end.appendChild(pay);
    end.appendChild(el('small', 'hub-tag', 'Pagará en la página segura de Mercado Pago.'));
    function clear() { general.textContent = ''; for (var k in errs) { errs[k].textContent = ''; ctl[k].removeAttribute('aria-invalid'); } }
    function show(e) {
      var map = (e && e.body && e.body.errors) || {}; var first = null; var rest = [];
      for (var k in map) { var m = [].concat(map[k])[0]; if (errs[k]) { errs[k].textContent = m; ctl[k].setAttribute('aria-invalid', 'true'); first = first || ctl[k]; } else rest.push(m); }
      if (!first && !rest.length) rest.push(e && e.status && e.status < 500 ? e.message : 'No pudimos continuar. No se le cobró nada. Inténtelo de nuevo en unos minutos.');
      general.textContent = rest.join(' '); if (first) first.focus();
    }
    // La misma clave mientras no cambien los datos: un reintento no crea otra compra.
    var key = uuid(); form.addEventListener('input', function () { key = uuid(); });
    function onSubmit(path, build) {
      form.addEventListener('submit', function (ev) {
        ev.preventDefault(); clear();
        var data = build(); data.accept_terms = terms.checked; data.currency = state.currency; data.idempotency_key = key;
        pay.disabled = true; pay.textContent = 'Un momento…';
        post(path, data).then(function (d) {
          var u = null; try { u = new URL(d.redirect_url); } catch (e) { u = null; }
          if (!u || u.protocol !== 'https:') throw new Error('sin enlace de pago');
          location.assign(u.href);
        }).catch(function (e) { pay.disabled = false; pay.textContent = submitText; show(e); if (window.console) console.warn('[hub-embed]', e); });
      });
    }
    return { form: form, ctl: ctl, errs: errs, add: add, two: two, end: end, pay: pay, terms: tx, onSubmit: onSubmit, show: show, clear: clear };
  }
  function totalLine(parent) { var t = el('div', 'hub-total'); t.setAttribute('aria-live', 'polite'); var v = el('span'); t.appendChild(el('span', null, 'Total de hoy')); t.appendChild(v); parent.appendChild(t); return v; }

  /** `plan`: id o código del plan. `original`: enlace de la web que se ofrece si el plan no se puede comprar aquí. */
  function openPlan(plan, original) {
    var dlg = openDialog('Contratar'); loading(dlg.body, 'Cargando plan');
    api('/catalog/plans', { ids: plan, currency: state.currency, lang: LANG }).then(function (rows) {
      var p = rows && rows[0]; if (!p || !p.sellable_online) throw new Error('plan no disponible');
      return api('/checkout/addons', { plan_id: p.id, currency: state.currency }).catch(function () { return []; }).then(function (addons) { drawPlan(dlg, p, addons || []); });
    }).catch(function (e) {
      dlg.body.innerHTML = ''; dlg.body.appendChild(el('p', null, 'Este plan no se puede comprar en línea por ahora.'));
      if (original) { var a = el('a', 'hub-btn', 'Enviar una solicitud'); a.href = original; dlg.body.appendChild(a); }
      if (window.console) console.warn('[hub-embed]', e);
    });
  }
  function drawPlan(dlg, p, addons) {
    dlg.body.innerHTML = ''; dlg.title.textContent = p.name;
    var cur = p.price.currency; var cyc = cycleLabel(p.cycle); var base = p.price.amount_minor; var coupon = '';
    var line = el('div', 'hub-price', money(base, cur)); if (cyc) line.appendChild(el('small', null, ' / ' + cyc)); dlg.body.appendChild(line);
    dlg.body.appendChild(el('p', 'hub-tag', (p.price.tax_included ? 'Precio con IGV.' : '') + (p.price.renewal_minor != null ? ' Al renovar: ' + money(p.price.renewal_minor, cur) + '.' : '')));
    var f = buyForm('Pagar con Mercado Pago');
    f.add(f.form, 'name', 'Nombre o razón social', { max: 300, auto: 'name' });
    f.add(f.form, 'email', 'Correo electrónico', { type: 'email', max: 255, auto: 'email', hint: 'Aquí le enviaremos sus accesos.' });
    var d = f.two(); f.add(d, 'doc_type', 'Documento', { options: DOCS }); f.add(d, 'doc_number', 'Número de documento', { max: 30, auto: 'off' });
    f.add(f.form, 'domain', 'Dominio (opcional)', { max: 253, optional: true, placeholder: 'miempresa.pe', auto: 'off' });
    var boxes = [];
    if (addons.length) {
      var fs = el('div', 'hub-field'); fs.appendChild(el('b', null, 'Servicios adicionales'));
      addons.forEach(function (a) {
        var l = el('label', 'hub-check'); var c = el('input'); c.type = 'checkbox'; c.checked = a.is_required; c.disabled = a.is_required; l.appendChild(c);
        l.appendChild(el('span', null, a.name + ' · ' + money(a.price.amount_minor, a.price.currency))); fs.appendChild(l);
        c.addEventListener('change', sum); boxes.push([c, a]);
      });
      f.form.appendChild(fs);
    }
    var cr = el('div', 'hub-row'); f.form.appendChild(cr);
    var cf = f.add(cr, 'coupon_code', 'Cupón (opcional)', { max: 64, optional: true, auto: 'off' }); cf.style.flex = '1';
    var cb = el('button', 'hub-btn ghost', 'Aplicar'); cb.type = 'button'; cb.style.marginBottom = '14px'; cr.appendChild(cb);
    var total = totalLine(f.form); f.form.appendChild(f.end); dlg.body.appendChild(f.form);
    function sum() { var t = base; boxes.forEach(function (b) { if (b[0].checked) t += b[1].price.amount_minor; }); total.textContent = money(t, cur); }
    sum();
    f.ctl.coupon_code.addEventListener('input', function () { if (coupon) { coupon = ''; base = p.price.amount_minor; sum(); } });
    cb.addEventListener('click', function () {
      f.clear(); var code = f.ctl.coupon_code.value.trim(); if (!code) { f.ctl.coupon_code.focus(); return; }
      cb.disabled = true;
      post('/checkout/coupon', { plan_id: p.id, coupon_code: code, currency: state.currency }).then(function (r) { cb.disabled = false; coupon = r.code; base = r.amount_minor; cb.textContent = 'Aplicado'; setTimeout(function () { cb.textContent = 'Aplicar'; }, 2000); sum(); })
        .catch(function (e) { cb.disabled = false; f.show(e); });
    });
    f.onSubmit('/checkout', function () {
      var c = f.ctl;
      return { plan_id: p.id, name: c.name.value.trim(), email: c.email.value.trim(), doc_type: c.doc_type.value, doc_number: c.doc_number.value.trim(), domain: c.domain.value.trim().toLowerCase() || null, coupon_code: c.coupon_code.value.trim() || null, addons: boxes.filter(function (b) { return b[0].checked; }).map(function (b) { return b[1].addon_product_id; }) };
    });
    f.ctl.name.focus();
  }
  function openDomain(domain) {
    var dlg = openDialog(domain); loading(dlg.body, 'Comprobando disponibilidad');
    getFresh('/checkout/domain?domain=' + encodeURIComponent(domain) + '&currency=' + state.currency).then(function (q) {
      dlg.body.innerHTML = '';
      if (!q.purchasable) { dlg.body.appendChild(el('p', null, q.status === 'unknown' ? 'No pudimos confirmar que esté libre. Inténtelo en unos minutos.' : 'Este dominio ya no se puede comprar en línea.')); return; }
      dlg.body.appendChild(el('p', 'hub-tag', 'Por 1 año, con IGV.' + (q.renew_amount_minor != null ? ' Al renovar: ' + money(q.renew_amount_minor, q.currency) + ' por año.' : '')));
      var f = buyForm('Pagar con Mercado Pago'); var d = f.two();
      f.add(d, 'doc_type', 'Documento', { options: DOCS }); f.add(d, 'doc_number', 'Número de documento', { max: 30, auto: 'off' });
      f.add(f.form, 'name', 'Nombre completo o razón social', { max: 200, auto: 'name', hint: 'El dominio quedará a este nombre.' });
      var holder = f.add(f.form, 'holder_name', 'Persona de contacto', { max: 200, hint: 'Quien representa a la empresa.' });
      f.add(f.form, 'email', 'Correo electrónico', { type: 'email', max: 255, auto: 'email' });
      f.add(f.form, 'phone', 'Teléfono con código de país', { type: 'tel', max: 25, auto: 'tel', placeholder: '+51 999888777' });
      f.add(f.form, 'address', 'Dirección', { max: 200, auto: 'street-address' });
      d = f.two(); f.add(d, 'city', 'Ciudad', { max: 100, auto: 'address-level2' }); f.add(d, 'state', 'Departamento o región', { max: 100, auto: 'address-level1' });
      f.add(d, 'postal_code', 'Código postal', { max: 20, auto: 'postal-code', placeholder: '15001' }); f.add(d, 'country', 'País (2 letras)', { max: 2, auto: 'country', value: 'PE' });
      f.terms.appendChild(document.createTextNode(' y que mis datos se envíen al registrador para poner el dominio a mi nombre.'));
      var sync = function () { holder.style.display = f.ctl.doc_type.value === 'ruc' ? '' : 'none'; }; f.ctl.doc_type.addEventListener('change', sync); sync();
      totalLine(f.form).textContent = money(q.amount_minor, q.currency); f.form.appendChild(f.end); dlg.body.appendChild(f.form);
      f.onSubmit('/checkout/domain', function () {
        var o = { domain: q.domain }; ['doc_type', 'doc_number', 'name', 'holder_name', 'email', 'phone', 'address', 'city', 'state', 'postal_code', 'country'].forEach(function (k) { o[k] = f.ctl[k].value.trim(); });
        if (o.doc_type !== 'ruc') o.holder_name = null; return o;
      });
      f.ctl.doc_type.focus();
    }).catch(function (e) { dlg.body.innerHTML = ''; dlg.body.appendChild(el('p', null, e.status && e.status < 500 ? e.message : 'No pudimos comprobarlo ahora. Inténtelo en unos minutos.')); });
  }
  /** Vuelta de Mercado Pago (?hub_compra=1). Solo informa: el pago lo confirma el sistema por su cuenta. */
  function showReturn() {
    var q = new URLSearchParams(location.search); if (q.get('hub_compra') !== '1') return;
    var st = q.get('collection_status') || q.get('status') || '';
    var ok = st === 'approved'; var wait = st === 'pending' || st === 'in_process';
    var dlg = openDialog(ok ? 'Gracias por su compra' : wait ? 'Su pago está en proceso' : 'El pago no se completó');
    dlg.body.appendChild(el('p', null, ok ? 'Apenas confirmemos el pago le enviaremos los siguientes pasos a su correo.' : wait ? 'Le avisaremos por correo cuando se confirme. No necesita pagar otra vez.' : 'Si no llegó a pagar, puede intentarlo de nuevo cuando quiera.'));
    var b = el('button', 'hub-btn', 'Entendido'); b.type = 'button'; b.addEventListener('click', dlg.close); dlg.body.appendChild(b);
    // Se quitan los datos del pago de la dirección para que recargar no repita el aviso.
    try { history.replaceState(null, '', location.pathname + location.hash); } catch (e) { /* sin historial */ }
  }
  /** Botones propios de la web: <a data-hub-comprar="PLAN"> o data-hub-comprar-dominio="dominio". Si no se puede comprar, el enlace sigue como siempre. */
  document.addEventListener('click', function (ev) {
    if (!shop.enabled || ev.defaultPrevented || ev.button !== 0 || ev.ctrlKey || ev.metaKey || ev.shiftKey) return;
    var t = ev.target && ev.target.closest ? ev.target.closest('[data-hub-comprar],[data-hub-comprar-dominio]') : null; if (!t) return;
    var domain = t.getAttribute('data-hub-comprar-dominio');
    if (domain) { if (!shop.domains_enabled) return; ev.preventDefault(); openDomain(domain); return; }
    ev.preventDefault(); openPlan(t.getAttribute('data-hub-comprar'), t.href || '');
  });
  function loadShop() {
    if (!TERMS || !window.HTMLDialogElement) return Promise.resolve();
    return getFresh('/checkout/options').then(function (o) { shop = { enabled: !!(o && o.enabled), domains_enabled: !!(o && o.enabled && o.domains_enabled) }; }).catch(function (e) { if (window.console) console.warn('[hub-embed]', e); });
  }

  function renderAll() {
    blocks.forEach(function (b) {
      var fn = RENDER[b.name];
      var wrap = mount(b.div);
      if (!fn) { wrap.appendChild(el('div', 'hub-msg', 'Bloque no disponible.')); return; }
      try { fn(b.div, wrap); } catch (e) { fail(wrap, e); }
    });
  }

  function init() {
    var nodes = document.querySelectorAll('[data-hub-block]');
    blocks = [];
    for (var i = 0; i < nodes.length; i++) { blocks.push({ div: nodes[i], name: nodes[i].getAttribute('data-hub-block') }); }
    if (TERMS) showReturn();
    loadShop().then(renderAll);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
