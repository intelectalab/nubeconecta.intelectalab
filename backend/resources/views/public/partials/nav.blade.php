@php
    $home = route('landing.home');
    // "Iniciar sesión" lleva al panel de staff (host stateful), no a /admin/ del host comercial:
    // los inquilinos entran por su propio subdominio y los prospectos usan "Prueba gratis".
    $panelStaffUrl = config('hub.commercial.panel_url') ?: 'https://panel.nubeconecta.com/admin/';
    $sell = [
        ['facturacion-y-cobranza', 'receipt_long', 'Facturación y cobranza', 'Sincronización con SUNAT y pasarelas'],
        ['portal-del-cliente', 'dashboard_customize', 'Portal del cliente', 'Marca blanca integral para tus usuarios'],
        ['soporte-y-sla', 'support_agent', 'Soporte y SLA', 'Mesa de ayuda y tiempos de garantía'],
        ['mapa-de-servicios', 'lan', 'Mapa de servicios', 'Monitoreo de nodos y latencia local'],
        ['asistente-ia', 'smart_toy', 'Asistente IA', 'Resolución automática L1 de hosting'],
        ['webs-conectadas', 'dns', 'Webs conectadas', 'Gestión multi-tenant de dominios'],
    ];
@endphp
<header class="fixed top-0 left-0 w-full z-50 shadow-[0_1px_8px_rgba(11,26,58,0.06)]">
    <aside class="h-10 w-full bg-on-secondary-fixed text-on-primary hidden sm:flex items-center justify-center px-4 font-body-sm text-body-sm">
        <div class="max-w-[1280px] w-full mx-auto flex items-center justify-center gap-space-sm text-center">
            <span class="opacity-90">Nuevo: plantillas de sitio listas para vender con tu marca</span>
            <a class="font-medium text-tertiary-fixed underline hover:text-on-primary transition-colors flex items-center gap-1" href="{{ route('landing.precios') }}">Ver planes <span class="text-[14px]">→</span></a>
        </div>
    </aside>
    <nav class="relative h-20 w-full bg-surface-container-lowest border-b border-surface-container">
        <input type="checkbox" id="navToggle" class="peer sr-only">
        <div class="max-w-[1280px] h-full mx-auto px-margin-mobile sm:px-margin flex items-center justify-between gap-space-sm">
            <div class="flex items-center gap-space-xl min-w-0">
                <a class="flex items-center gap-space-sm group shrink-0" href="{{ $home }}">
                    <img src="/img/logo-nubeconecta.png" alt="NubeConecta" width="882" height="160" class="h-6 sm:h-8 w-auto">
                </a>
                <div class="hidden xl:flex items-center gap-space-md">
                    <div class="relative group">
                        <button class="flex items-center gap-1 font-body-md text-body-md text-on-surface-variant hover:text-on-surface py-2 transition-colors" type="button">
                            <span>Producto</span><span class="material-symbols-outlined text-[18px] transition-transform duration-200 group-hover:rotate-180">expand_more</span>
                        </button>
                        <div class="absolute left-0 top-full pt-2 opacity-0 translate-y-1 invisible group-hover:opacity-100 group-hover:translate-y-0 group-hover:visible transition-all duration-200 z-50 w-72">
                            <div class="bg-surface-container-lowest rounded-xl p-space-sm border border-surface-container shadow-[0_10px_25px_-5px_rgba(11,26,58,0.1)] flex flex-col gap-1">
                                @foreach ($sell as [$slug, $icon, $title, $desc])
                                    <a class="flex items-start gap-space-sm p-space-sm rounded-lg hover:bg-surface-container-low transition-colors" href="{{ $home }}#{{ $slug }}">
                                        <span class="material-symbols-outlined text-primary-container text-[20px] mt-0.5">{{ $icon }}</span>
                                        <div>
                                            <div class="font-body-md text-body-md font-semibold text-on-surface">{{ $title }}</div>
                                            <div class="font-body-sm text-body-sm text-on-surface-variant">{{ $desc }}</div>
                                        </div>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    <a class="font-body-md text-body-md text-on-surface-variant hover:text-on-surface transition-colors py-2" href="{{ $home }}#que-puedes-vender">Qué puedes vender</a>
                    <a class="font-body-md text-body-md text-on-surface-variant hover:text-on-surface transition-colors py-2" href="{{ route('landing.precios') }}">Precios</a>
                    <a class="font-body-md text-body-md text-on-surface-variant hover:text-on-surface transition-colors py-2" href="{{ route('landing.videos') }}">Videos</a>
                    <a class="font-body-md text-body-md text-on-surface-variant hover:text-on-surface transition-colors py-2" href="{{ route('landing.blog') }}">Blog</a>
                    <a class="font-body-md text-body-md text-on-surface-variant hover:text-on-surface transition-colors py-2" href="{{ route('landing.ayuda') }}">Ayuda</a>
                </div>
            </div>
            <div class="flex items-center gap-space-sm sm:gap-space-md shrink-0">
                <a class="hidden sm:inline-block font-body-md text-body-md font-medium text-on-surface hover:text-primary-container transition-colors" href="{{ $panelStaffUrl }}">Iniciar sesión</a>
                <a class="h-10 sm:h-12 px-3.5 sm:px-6 rounded-xl bg-primary-container hover:bg-primary text-on-primary font-body-sm sm:font-body-md text-body-sm sm:text-body-md font-semibold flex items-center justify-center whitespace-nowrap transition-colors shadow-[0_4px_12px_rgba(0,86,178,0.2)] active:scale-[0.99]" href="{{ route('landing.registro') }}">Prueba gratis</a>
                <label for="navToggle" aria-label="Abrir o cerrar menú" class="xl:hidden w-11 h-11 -mr-1 rounded-xl flex items-center justify-center text-on-surface hover:bg-surface-container-low cursor-pointer transition-colors">
                    <span id="navMenuIcon" class="material-symbols-outlined text-[26px]">menu</span>
                    <span id="navCloseIcon" class="material-symbols-outlined text-[26px] hidden">close</span>
                </label>
            </div>
        </div>
        {{-- Menú móvil/tablet (visible <xl): se abre con el checkbox #navToggle (sin JS) --}}
        <div id="navMobilePanel" class="xl:hidden hidden peer-checked:flex flex-col absolute top-full inset-x-0 bg-surface-container-lowest border-b border-surface-container shadow-[0_12px_24px_-6px_rgba(11,26,58,0.12)] px-margin py-space-sm gap-0.5 max-h-[calc(100vh-80px)] sm:max-h-[calc(100vh-120px)] overflow-y-auto">
            <span class="px-2 pt-2 pb-1 font-eyebrow text-[11px] font-bold tracking-wide text-on-surface-variant uppercase">Producto</span>
            @foreach ($sell as [$slug, $icon, $title, $desc])
                <a class="flex items-center gap-space-sm py-2.5 px-2 rounded-lg hover:bg-surface-container-low transition-colors" href="{{ $home }}#{{ $slug }}">
                    <span class="material-symbols-outlined text-primary-container text-[20px]">{{ $icon }}</span>
                    <span class="font-body-md text-body-md font-medium text-on-surface">{{ $title }}</span>
                </a>
            @endforeach
            <div class="h-px bg-surface-container my-2"></div>
            <a class="py-3 px-2 rounded-lg hover:bg-surface-container-low font-body-md text-body-md text-on-surface" href="{{ $home }}#que-puedes-vender">Qué puedes vender</a>
            <a class="py-3 px-2 rounded-lg hover:bg-surface-container-low font-body-md text-body-md text-on-surface" href="{{ route('landing.precios') }}">Precios</a>
            <a class="py-3 px-2 rounded-lg hover:bg-surface-container-low font-body-md text-body-md text-on-surface" href="{{ route('landing.videos') }}">Videos</a>
            <a class="py-3 px-2 rounded-lg hover:bg-surface-container-low font-body-md text-body-md text-on-surface" href="{{ route('landing.blog') }}">Blog</a>
            <a class="py-3 px-2 rounded-lg hover:bg-surface-container-low font-body-md text-body-md text-on-surface" href="{{ route('landing.ayuda') }}">Ayuda</a>
            <div class="h-px bg-surface-container my-2"></div>
            <a class="py-3 px-2 rounded-lg hover:bg-surface-container-low font-body-md text-body-md font-medium text-on-surface" href="{{ $panelStaffUrl }}">Iniciar sesión</a>
            <a class="mt-1 mb-1 h-12 rounded-xl bg-primary-container hover:bg-primary text-on-primary font-body-md text-body-md font-semibold flex items-center justify-center transition-colors" href="{{ route('landing.registro') }}">Prueba gratis</a>
        </div>
    </nav>
</header>
