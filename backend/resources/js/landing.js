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

function init() {
    initPricingToggles();
    initFaqAccordions();
    initSubdomainCheck();
    initMobileNav();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
