@php
    // Enlaces de compra de infraestructura salen al sistema de ventas EXTERNO (configurable).
    $ap = config('hub.commercial.alojamientoplus_url') ?: 'https://alojamientoplus.com';
@endphp
<footer class="w-full bg-on-secondary-fixed text-on-primary">
    <div class="max-w-[1280px] mx-auto px-margin pt-space-xl pb-space-lg">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-space-xl pb-space-xl border-b border-secondary/40">
            <div class="lg:col-span-2 flex flex-col items-start gap-space-md">
                <div class="flex items-center gap-space-sm">
                    <div class="w-8 h-8 rounded-xl bg-primary-container text-on-primary flex items-center justify-center"><span class="material-symbols-outlined text-[18px]">hub</span></div>
                    <span class="font-headline-sm text-headline-sm font-bold tracking-tight text-on-primary">nube<span class="text-primary-fixed-dim">conecta</span></span>
                </div>
                <p class="font-body-md text-body-md text-surface-variant max-w-sm">Tu negocio de hosting, con tu marca. Infraestructura soberana y automatización cloud para agencias y MSPs en Perú y la región andina.</p>
                <div class="inline-flex items-center gap-2.5 px-3 py-1.5 rounded-full bg-tertiary/60 border border-tertiary-fixed/30 text-tertiary-fixed font-code-sm text-code-sm">
                    <span class="w-2 h-2 rounded-full bg-tertiary-fixed animate-pulse-dot"></span><span>Todos los sistemas operativos</span>
                </div>
            </div>
            <div class="flex flex-col gap-space-sm">
                <h4 class="font-eyebrow text-eyebrow uppercase text-surface-variant font-semibold tracking-wider">Producto</h4>
                <ul class="flex flex-col gap-2 font-body-sm text-body-sm text-surface-variant">
                    <li class="hover:text-on-primary transition-colors"><a href="{{ route('landing.home') }}#facturacion-y-cobranza">Facturación y cobranza</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ route('landing.home') }}#portal-del-cliente">Portal del cliente</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ route('landing.home') }}#soporte-y-sla">Soporte y SLA</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ route('landing.home') }}#mapa-de-servicios">Mapa de servicios</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ route('landing.home') }}#asistente-ia">Asistente IA</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ route('landing.home') }}#webs-conectadas">Webs conectadas</a></li>
                </ul>
            </div>
            <div class="flex flex-col gap-space-sm">
                <h4 class="font-eyebrow text-eyebrow uppercase text-surface-variant font-semibold tracking-wider">Qué vender</h4>
                <ul class="flex flex-col gap-2 font-body-sm text-body-sm text-surface-variant">
                    <li class="hover:text-on-primary transition-colors"><a href="{{ $ap }}" rel="noopener">Reseller cPanel NVMe</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ $ap }}" rel="noopener">VPS Administrados</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ $ap }}" rel="noopener">Cloud Empresarial</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ $ap }}" rel="noopener">Dominios .PE y gTLD</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ $ap }}" rel="noopener">Certificados SSL / TLS</a></li>
                </ul>
            </div>
            <div class="flex flex-col gap-space-sm">
                <h4 class="font-eyebrow text-eyebrow uppercase text-surface-variant font-semibold tracking-wider">Recursos</h4>
                <ul class="flex flex-col gap-2 font-body-sm text-body-sm text-surface-variant">
                    <li class="hover:text-on-primary transition-colors"><a href="{{ route('landing.videos') }}">Videos y tutoriales</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ route('landing.blog') }}">Blog de infraestructura</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ route('landing.ayuda') }}">Centro de ayuda</a></li>
                </ul>
            </div>
            <div class="flex flex-col gap-space-sm">
                <h4 class="font-eyebrow text-eyebrow uppercase text-surface-variant font-semibold tracking-wider">Legal &amp; Empresa</h4>
                <ul class="flex flex-col gap-2 font-body-sm text-body-sm text-surface-variant mb-space-sm">
                    <li class="hover:text-on-primary transition-colors"><a href="{{ route('landing.home') }}#que-puedes-vender">Sobre NubeConecta</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ route('landing.terminos') }}">Términos del servicio</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ route('landing.privacidad') }}">Privacidad de datos</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ route('landing.reembolsos') }}">Reembolsos y cancelaciones</a></li>
                    <li class="hover:text-on-primary transition-colors"><a href="{{ route('landing.precios') }}#comparativa">Acuerdos SLA 99.9%</a></li>
                </ul>
                <a class="p-3 border border-surface-variant/40 rounded-xl bg-secondary/20 hover:bg-secondary/40 transition-colors flex items-center gap-space-sm" href="{{ route('landing.libro') }}">
                    <span class="material-symbols-outlined text-surface-variant text-[24px]">menu_book</span>
                    <div class="flex flex-col">
                        <span class="font-body-sm text-body-sm font-semibold text-on-primary leading-tight">Libro de</span>
                        <span class="font-body-sm text-body-sm text-surface-variant leading-tight">Reclamaciones</span>
                    </div>
                </a>
            </div>
        </div>
        <div class="pt-space-md flex flex-col md:flex-row items-center justify-between gap-space-sm font-code-sm text-code-sm text-surface-variant">
            <div class="text-center md:text-left"><span>© {{ date('Y') }} NubeConecta · Grupo de Soluciones Creativas S.A.C. · RUC 20607431117</span></div>
            <div class="flex items-center gap-space-md">
                <a aria-label="LinkedIn" class="text-surface-variant hover:text-on-primary transition-colors" href="#"><span class="material-symbols-outlined text-[18px]">share</span></a>
                <a aria-label="Canal de soporte" class="text-surface-variant hover:text-on-primary transition-colors" href="{{ route('landing.ayuda') }}"><span class="material-symbols-outlined text-[18px]">forum</span></a>
                <a aria-label="Estado de servicios" class="text-surface-variant hover:text-on-primary transition-colors" href="#"><span class="material-symbols-outlined text-[18px]">rss_feed</span></a>
            </div>
        </div>
    </div>
</footer>
