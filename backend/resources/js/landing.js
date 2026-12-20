// JS de la web comercial (landing). Se sirve como bundle de Vite desde 'self'
// para cumplir la CSP (script-src 'self'); por eso NO debe haber <script> inline
// en las vistas public.*. Cada bloque se activa solo si sus elementos existen.

function initPricingToggles() {
    const btnMensual = document.getElementById('toggle-mensual');
    const btnAnual = document.getElementById('toggle-anual');
    const btnSoles = document.getElementById('currency-soles');
    const btnUsd = document.getElementById('currency-usd');
    const priceNodes = document.querySelectorAll('.price-val');
    if (priceNodes.length === 0) return;

    let isAnnual = false;
    let currency = 'soles';

    function updatePrices() {
        priceNodes.forEach((node) => {
            let key;
            if (currency === 'soles') {
                key = isAnnual ? 'data-s-ano' : 'data-s-mes';
            } else {
                key = isAnnual ? 'data-u-ano' : 'data-u-mes';
            }
            const val = node.getAttribute(key);
            if (val) node.textContent = val;
        });
    }

    if (btnMensual && btnAnual) {
        btnMensual.addEventListener('click', () => {
            isAnnual = false;
            btnMensual.className = 'px-4 py-1.5 rounded-lg bg-surface-container-lowest text-primary-container font-body-sm font-semibold shadow-sm transition-all';
            btnAnual.className = 'px-4 py-1.5 rounded-lg text-on-surface-variant hover:text-on-secondary-fixed font-body-sm font-semibold flex items-center gap-1.5 transition-all';
            updatePrices();
        });
        btnAnual.addEventListener('click', () => {
            isAnnual = true;
            btnAnual.className = 'px-4 py-1.5 rounded-lg bg-surface-container-lowest text-primary-container font-body-sm font-semibold shadow-sm flex items-center gap-1.5 transition-all';
            btnMensual.className = 'px-4 py-1.5 rounded-lg text-on-surface-variant hover:text-on-secondary-fixed font-body-sm font-semibold transition-all';
            updatePrices();
        });
    }

    if (btnSoles && btnUsd) {
        btnSoles.addEventListener('click', () => {
            currency = 'soles';
            btnSoles.className = 'px-3 py-1.5 rounded-lg bg-surface-container-lowest text-primary-container font-semibold shadow-sm transition-all';
            btnUsd.className = 'px-3 py-1.5 rounded-lg text-on-surface-variant hover:text-on-secondary-fixed font-semibold transition-all';
            updatePrices();
        });
        btnUsd.addEventListener('click', () => {
            currency = 'usd';
            btnUsd.className = 'px-3 py-1.5 rounded-lg bg-surface-container-lowest text-primary-container font-semibold shadow-sm transition-all';
            btnSoles.className = 'px-3 py-1.5 rounded-lg text-on-surface-variant hover:text-on-secondary-fixed font-semibold transition-all';
            updatePrices();
        });
    }
}

function initFaqAccordions() {
    document.querySelectorAll('.faq-item').forEach((item) => {
        const button = item.querySelector('button');
        const body = item.querySelector('.faq-body');
        const chevron = item.querySelector('.faq-chevron');
        if (!button || !body) return;
        button.addEventListener('click', () => {
            const isHidden = body.classList.contains('hidden');
            body.classList.toggle('hidden', !isHidden);
            if (chevron) chevron.classList.toggle('rotate-180', isHidden);
        });
    });
}

function initSubdomainCheck() {
    const input = document.getElementById('subdomain');
    const status = document.getElementById('subdomain-status');
    if (!input || !status) return;
    const checkUrl = input.dataset.checkUrl;
    if (!checkUrl) return;

    const form = input.form;
    let timer = null;
    let available = null; // null = sin verificar, true/false = resultado
    const messages = {
        invalid_format: 'Usa de 3 a 30 letras, números o guiones',
        reserved: 'Ese nombre no está disponible',
        taken: 'Ya está en uso',
    };

    function show(ok, text) {
        status.className = 'inline-flex items-center gap-1 font-code-sm text-code-sm font-semibold ' + (ok ? 'text-tertiary-container' : 'text-error');
        status.textContent = text;
        input.setAttribute('aria-invalid', ok ? 'false' : 'true');
    }

    input.addEventListener('input', () => {
        input.value = input.value.toLowerCase().replace(/[^a-z0-9-]/g, '');
        status.textContent = '';
        available = null;
        clearTimeout(timer);
        if (input.value.length < 3) return;
        timer = setTimeout(() => {
            fetch(checkUrl + '?valor=' + encodeURIComponent(input.value), { headers: { Accept: 'application/json' } })
                .then((r) => (r.ok ? r.json() : null))
                .then((d) => {
                    if (!d) return;
                    available = d.available;
                    show(d.available, d.available ? 'Disponible' : (messages[d.reason] || 'No disponible'));
                })
                .catch(() => {});
        }, 350);
    });

    if (form) {
        form.addEventListener('submit', (e) => {
            if (available === false) {
                e.preventDefault();
                show(false, 'Elige otra dirección disponible');
                input.focus();
            }
        });
    }
}

// Menú móvil/tablet: el abrir/cerrar lo hace el checkbox #navToggle (CSS puro), pero el
// ícono (menu/close) y el cierre al elegir un enlace necesitan JS, porque los íconos no son
// hermanos del input y `peer-checked:` no los alcanza.
function initMobileNav() {
    const toggle = document.getElementById('navToggle');
    if (!toggle) return;
    const menuIcon = document.getElementById('navMenuIcon');
    const closeIcon = document.getElementById('navCloseIcon');
    const panel = document.getElementById('navMobilePanel');

    function sync() {
        if (menuIcon) menuIcon.classList.toggle('hidden', toggle.checked);
        if (closeIcon) closeIcon.classList.toggle('hidden', !toggle.checked);
    }
    toggle.addEventListener('change', sync);
    sync();

    // Al tocar un enlace del menú (anclas de la misma página incluidas), cerrarlo.
    if (panel) {
        panel.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => {
                toggle.checked = false;
                sync();
            });
        });
    }
}

// Consentimiento de cookies. El banner (public/partials/cookie-consent.blade.php) solo se
// renderiza si hay analítica configurada; aquí se muestra, se recuerda la elección y, al
// aceptar, se carga GA4/Meta. Los IDs llegan por data-* (no hay <script> inline, por la CSP).
function initCookieConsent() {
    const box = document.getElementById('cookie-consent');
    if (!box) return;
    const KEY = 'nc_cookie_consent';
    const ga4 = box.dataset.ga4 || '';
    const meta = box.dataset.meta || '';
    let loaded = false;

    function read() { try { return window.localStorage.getItem(KEY); } catch (e) { return null; } }
    function write(v) { try { window.localStorage.setItem(KEY, v); } catch (e) {} }

    function loadAnalytics() {
        if (loaded) return;
        loaded = true;
        if (ga4) {
            window.dataLayer = window.dataLayer || [];
            window.gtag = function () { window.dataLayer.push(arguments); };
            window.gtag('js', new Date());
            window.gtag('config', ga4, { anonymize_ip: true });
            const g = document.createElement('script');
            g.async = true;
            g.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(ga4);
            document.head.appendChild(g);
        }
        if (meta) {
            !(function (f, b, e, v, n, t, s) { if (f.fbq) return; n = f.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); }; if (!f._fbq) f._fbq = n; n.push = n; n.loaded = !0; n.version = '2.0'; n.queue = []; t = b.createElement(e); t.async = !0; t.src = v; s = b.getElementsByTagName(e)[0]; s.parentNode.insertBefore(t, s); })(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
            window.fbq('init', meta);
            window.fbq('track', 'PageView');
        }
    }

    const stored = read();
    if (stored === 'accepted') { loadAnalytics(); return; }
    if (stored === 'rejected') return;

    box.hidden = false;
    // Dos cuadros para que la transición de aparición se aplique tras mostrar el banner.
    window.requestAnimationFrame(() => box.classList.remove('opacity-0', 'translate-y-2'));
    box.addEventListener('click', (ev) => {
        const btn = ev.target.closest ? ev.target.closest('[data-cookie-choice]') : null;
        if (!btn) return;
        const choice = btn.getAttribute('data-cookie-choice');
        write(choice);
        box.hidden = true;
        if (choice === 'accepted') loadAnalytics();
    });
}

function init() {
    initPricingToggles();
    initFaqAccordions();
    initSubdomainCheck();
    initMobileNav();
    initCookieConsent();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
