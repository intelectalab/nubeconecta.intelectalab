@php($apUrl = config('hub.commercial.alojamientoplus_url') ?: 'https://alojamientoplus.com')
<!-- 2. AUDIENCE STRIP -->
<section class="w-full bg-surface-container-lowest py-16">
<div class="max-w-[1200px] mx-auto px-margin flex flex-col items-center gap-8">
<h2 class="font-headline-sm text-headline-sm font-semibold text-center text-on-surface-variant max-w-[760px]">
        Hecho para proveedores de hosting, agencias web y equipos de TI de Perú y Latinoamérica
      </h2>
<div class="w-full grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 items-center">
<div class="h-14 rounded-lg bg-surface-container-low flex items-center justify-center px-4 transition-colors hover:bg-surface-container">
<span class="font-headline-sm text-[14px] font-bold tracking-tight text-secondary/70 uppercase">Tu logo aquí</span>
</div>
<div class="h-14 rounded-lg bg-surface-container-low flex items-center justify-center px-4 transition-colors hover:bg-surface-container">
<span class="font-headline-sm text-[14px] font-bold tracking-tight text-secondary/70 uppercase">Tu logo aquí</span>
</div>
<div class="h-14 rounded-lg bg-surface-container-low flex items-center justify-center px-4 transition-colors hover:bg-surface-container">
<span class="font-headline-sm text-[14px] font-bold tracking-tight text-secondary/70 uppercase">Tu logo aquí</span>
</div>
<div class="h-14 rounded-lg bg-surface-container-low flex items-center justify-center px-4 transition-colors hover:bg-surface-container">
<span class="font-headline-sm text-[14px] font-bold tracking-tight text-secondary/70 uppercase">Tu logo aquí</span>
</div>
<div class="h-14 rounded-lg bg-surface-container-low flex items-center justify-center px-4 transition-colors hover:bg-surface-container">
<span class="font-headline-sm text-[14px] font-bold tracking-tight text-secondary/70 uppercase">Tu logo aquí</span>
</div>
<div class="h-14 rounded-lg bg-surface-container-low flex items-center justify-center px-4 transition-colors hover:bg-surface-container">
<span class="font-headline-sm text-[14px] font-bold tracking-tight text-secondary/70 uppercase">Tu logo aquí</span>
</div>
</div>
</div>
</section>
<!-- 3. DEMO VIDEO SECTION -->
<section class="w-full bg-surface-container-low py-[96px]" id="demo-video">
<div class="max-w-[1200px] mx-auto px-margin flex flex-col gap-12">
<div class="flex flex-col items-center text-center gap-2 max-w-[800px] mx-auto">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">DEMO</span>
<h2 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Mira cómo un proveedor lanza su marca en 6 minutos
        </h2>
<p class="font-body-lg text-body-lg text-on-surface-variant">
          Desde la configuración de DNS hasta tu primera factura electrónica SUNAT cobrada.
        </p>
</div>
<div class="grid grid-cols-1 lg:grid-cols-12 gap-space-lg items-stretch">
<!-- 16:9 Video Player Viewport -->
<div class="lg:col-span-7 min-w-0 rounded-2xl bg-on-secondary-fixed overflow-hidden shadow-xl relative aspect-video lg:aspect-auto flex items-center justify-center group cursor-pointer">
<!-- Background Dashboard Preview Representation -->
<div class="absolute inset-0 bg-gradient-to-tr from-on-secondary-fixed via-secondary/40 to-surface-variant/20 opacity-80 group-hover:scale-105 transition-transform duration-500"></div>
<div class="absolute inset-0 p-6 flex flex-col justify-between opacity-40">
<div class="flex items-center justify-between text-on-primary font-code-sm text-[11px]">
<span class="px-2 py-1 rounded bg-on-primary/10">DNS: ns1.tumarca.pe</span>
<span>ESTADO: CONECTADO</span>
</div>
<div class="flex items-center gap-4 text-on-primary">
<span class="material-symbols-outlined text-[32px]">bar_chart</span>
<div class="h-2 w-32 bg-primary-container rounded-full"></div>
</div>
</div>
<!-- Play Button -->
<div class="relative z-10 w-20 h-20 rounded-full bg-primary-container text-on-primary flex items-center justify-center shadow-2xl transition-transform duration-200 group-hover:scale-110 active:scale-95">
<span class="material-symbols-outlined text-[42px] ml-1" style="font-variation-settings: 'FILL' 1;">play_arrow</span>
</div>
<!-- Duration Badge -->
<div class="absolute bottom-4 right-4 z-10 px-3 py-1 rounded-md bg-on-secondary-fixed/90 backdrop-blur-sm text-on-primary font-code-sm text-code-sm font-semibold">
            06:14
          </div>
</div>
<!-- Chapters Card -->
<div class="lg:col-span-5 rounded-2xl bg-surface-container-lowest p-6 shadow-md flex flex-col justify-between">
<div>
<h3 class="font-headline-sm text-headline-sm font-bold text-on-secondary-fixed mb-4">
              Capítulos del recorrido
            </h3>
<div class="flex flex-col gap-3 font-body-md text-body-md">
<div class="flex items-center gap-3 p-2.5 rounded-lg bg-surface-container-low text-on-secondary-fixed hover:bg-surface-container transition-colors cursor-pointer">
<span class="font-code-sm text-code-sm font-semibold text-primary-container bg-surface-container-lowest px-2 py-1 rounded">00:00</span>
<span class="font-medium">Configura tu marca y colores</span>
</div>
<div class="flex items-center gap-3 p-2.5 rounded-lg hover:bg-surface-container-low text-on-secondary-fixed transition-colors cursor-pointer">
<span class="font-code-sm text-code-sm font-semibold text-primary-container bg-surface-container-low px-2 py-1 rounded">01:20</span>
<span class="font-medium">Carga tu catálogo y planes</span>
</div>
<div class="flex items-center gap-3 p-2.5 rounded-lg hover:bg-surface-container-low text-on-secondary-fixed transition-colors cursor-pointer">
<span class="font-code-sm text-code-sm font-semibold text-primary-container bg-surface-container-low px-2 py-1 rounded">02:40</span>
<span class="font-medium">Conecta tu pasarela de pago</span>
</div>
<div class="flex items-center gap-3 p-2.5 rounded-lg hover:bg-surface-container-low text-on-secondary-fixed transition-colors cursor-pointer">
<span class="font-code-sm text-code-sm font-semibold text-primary-container bg-surface-container-low px-2 py-1 rounded">03:50</span>
<span class="font-medium">Publica tu web con WordPress</span>
</div>
<div class="flex items-center gap-3 p-2.5 rounded-lg hover:bg-surface-container-low text-on-secondary-fixed transition-colors cursor-pointer">
<span class="font-code-sm text-code-sm font-semibold text-primary-container bg-surface-container-low px-2 py-1 rounded">05:10</span>
<span class="font-medium">Tu primer cobro y factura SUNAT</span>
</div>
</div>
</div>
<div class="pt-4 mt-2">
<a class="font-body-md text-body-md font-semibold text-primary-container hover:text-primary flex items-center gap-1.5 transition-colors" href="{{ route('landing.videos') }}">
<span>Ver todos los videos</span>
<span class="text-[18px]">→</span>
</a>
</div>
</div>
</div>
</div>
</section>
<!-- 4. WHAT YOU CAN SELL -->
<section class="w-full bg-surface-container-lowest py-[96px]" id="que-puedes-vender">
<div class="max-w-[1200px] mx-auto px-margin flex flex-col gap-12">
<div class="flex flex-col items-center text-center gap-2 max-w-[800px] mx-auto">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">CATÁLOGO</span>
<h2 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Todo lo que vendes, en un solo catálogo
        </h2>
<p class="font-body-lg text-body-lg text-on-surface-variant">
          Aprovisionamiento automático y facturación recurrente para todo tu portafolio tecnológico.
        </p>
</div>
<!-- 4x3 Grid (12 items) -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
<!-- 1 -->
<div class="p-5 rounded-[14px] bg-surface-container-low hover:bg-surface-container transition-all duration-200 flex flex-col gap-2.5 shadow-sm">
<span class="material-symbols-outlined text-[28px] text-primary-container">dns</span>
<h3 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Hosting compartido</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">cPanel automatizado con cuotas de disco y transferencias.</p>
</div>
<!-- 2 -->
<div class="p-5 rounded-[14px] bg-surface-container-low hover:bg-surface-container transition-all duration-200 flex flex-col gap-2.5 shadow-sm">
<span class="material-symbols-outlined text-[28px] text-primary-container">group_work</span>
<h3 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Hosting reseller</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">Paquetes WHM multi-cuenta con límites asignados.</p>
</div>
<!-- 3 -->
<div class="p-5 rounded-[14px] bg-surface-container-low hover:bg-surface-container transition-all duration-200 flex flex-col gap-2.5 shadow-sm">
<span class="material-symbols-outlined text-[28px] text-primary-container">memory</span>
<h3 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Servidores VPS</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">Instancias Linux/Windows escalables bajo demanda.</p>
</div>
<!-- 4 -->
<div class="p-5 rounded-[14px] bg-surface-container-low hover:bg-surface-container transition-all duration-200 flex flex-col gap-2.5 shadow-sm">
<span class="material-symbols-outlined text-[28px] text-primary-container">storage</span>
<h3 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Servidores dedicados</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">Hardware físico de alto rendimiento y puertos 1Gbps.</p>
</div>
<!-- 5 -->
<div class="p-5 rounded-[14px] bg-surface-container-low hover:bg-surface-container transition-all duration-200 flex flex-col gap-2.5 shadow-sm">
<span class="material-symbols-outlined text-[28px] text-primary-container">cloud_queue</span>
<h3 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Cloud (AWS, Azure, GCP)</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">Integración de créditos y facturación en moneda local.</p>
</div>
<!-- 6 -->
<div class="p-5 rounded-[14px] bg-surface-container-low hover:bg-surface-container transition-all duration-200 flex flex-col gap-2.5 shadow-sm">
<span class="material-symbols-outlined text-[28px] text-primary-container">language</span>
<h3 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Dominios (.pe, .com, .lat)</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">Registro y renovación con EPP y DNS integrado.</p>
</div>
<!-- 7 -->
<div class="p-5 rounded-[14px] bg-surface-container-low hover:bg-surface-container transition-all duration-200 flex flex-col gap-2.5 shadow-sm">
<span class="material-symbols-outlined text-[28px] text-primary-container">lock_reset</span>
<h3 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Certificados SSL</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">Wildcard, DV y EV con instalación desatendida.</p>
</div>
<!-- 8 -->
<div class="p-5 rounded-[14px] bg-surface-container-low hover:bg-surface-container transition-all duration-200 flex flex-col gap-2.5 shadow-sm">
<span class="material-symbols-outlined text-[28px] text-primary-container">mail</span>
<h3 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Correo corporativo</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">Licencias Workspace, cPanel y Microsoft 365.</p>
</div>
<!-- 9 -->
<div class="p-5 rounded-[14px] bg-surface-container-low hover:bg-surface-container transition-all duration-200 flex flex-col gap-2.5 shadow-sm">
<span class="material-symbols-outlined text-[28px] text-primary-container">web</span>
<h3 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Páginas web</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">Planes de diseño y mantenimiento mensual paquetizado.</p>
</div>
<!-- 10 -->
<div class="p-5 rounded-[14px] bg-surface-container-low hover:bg-surface-container transition-all duration-200 flex flex-col gap-2.5 shadow-sm">
<span class="material-symbols-outlined text-[28px] text-primary-container">shopping_bag</span>
<h3 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Tiendas virtuales</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">WooCommerce y plataformas e-commerce llave en mano.</p>
</div>
<!-- 11 -->
<div class="p-5 rounded-[14px] bg-surface-container-low hover:bg-surface-container transition-all duration-200 flex flex-col gap-2.5 shadow-sm">
<span class="material-symbols-outlined text-[28px] text-primary-container">school</span>
<h3 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Aulas Moodle</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">Hosting optimizado para instituciones educativas.</p>
</div>
<!-- 12 -->
<div class="p-5 rounded-[14px] bg-surface-container-low hover:bg-surface-container transition-all duration-200 flex flex-col gap-2.5 shadow-sm">
<span class="material-symbols-outlined text-[28px] text-primary-container">build</span>
<h3 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Servicios a medida</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">Soporte por horas, backups y consultoría TI.</p>
</div>
</div>
<div class="text-center">
<span class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-surface-container text-on-secondary-fixed font-code-sm text-code-sm font-semibold">
<span class="material-symbols-outlined text-[16px] text-primary-container">add_circle</span>
          Crea cualquier servicio nuevo sin programar.
        </span>
</div>
</div>
</section>
<!-- 5. FEATURE BLOCKS (6 blocks alternating backgrounds & sides) -->
<!-- 5a. Facturación y cobranza (White, Text Left, Mockup Right) -->
<section class="w-full bg-surface-container-lowest py-[96px]" id="facturacion-y-cobranza">
<div class="max-w-[1200px] mx-auto px-margin grid grid-cols-1 lg:grid-cols-12 gap-space-xl items-center">
<div class="lg:col-span-5 flex flex-col items-start gap-4">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">COBRANZA SIN FRICCIÓN</span>
<h3 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Cobra a tiempo sin perseguir a nadie
        </h3>
<p class="font-body-lg text-body-lg text-secondary">
          Automatiza el ciclo de cobro de principio a fin según las regulaciones tributarias peruanas.
        </p>
<div class="flex flex-col gap-2.5 pt-2">
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Factura, boleta, notas de crédito y débito SUNAT</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Avisos automáticos 30, 15, 7 y 3 días antes</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Suspensión y reactivación automáticas</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Pago con tarjeta, PayPal o transferencia con voucher</span>
</div>
</div>
<a class="font-body-md text-body-md font-semibold text-primary-container hover:text-primary flex items-center gap-1 mt-3" href="#facturacion-y-cobranza">
<span>Ver cómo funciona</span>
<span class="text-[18px]">→</span>
</a>
</div>
<div class="lg:col-span-7">
<div class="rounded-xl bg-surface-container-low p-6 shadow-md flex flex-col gap-4">
<div class="flex items-center justify-between pb-3 bg-surface-container-lowest p-4 rounded-lg">
<div>
<span class="font-eyebrow text-eyebrow uppercase text-on-surface-variant">Comprobante Electrónico</span>
<h4 class="font-headline-sm text-[18px] font-bold text-on-secondary-fixed font-code-sm">Factura Electrónica F001-00892</h4>
</div>
<div class="text-right">
<span class="font-headline-sm text-[22px] font-extrabold text-primary-container font-code-sm">S/ 450.00</span>
<span class="block font-body-sm text-[11px] text-on-surface-variant">Inc. 18% IGV</span>
</div>
</div>
<!-- SUNAT Status Timeline -->
<div class="bg-surface-container-lowest p-4 rounded-lg flex flex-col gap-3">
<span class="font-eyebrow text-eyebrow uppercase font-semibold text-on-secondary-fixed">Estado de Validación OSE/SUNAT</span>
<div class="flex items-center gap-3">
<span class="w-3 h-3 rounded-full bg-tertiary-container"></span>
<span class="font-code-sm text-code-sm font-semibold text-tertiary-container">Código 0001: La Factura ha sido aceptada</span>
</div>
<p class="font-body-sm text-body-sm text-on-surface-variant font-code-sm">Hash: 8k19xL0+zM5y9VqP1A== · Envío inmediato vía WebService</p>
</div>
<!-- Payment Options -->
<div class="grid grid-cols-2 gap-3">
<div class="p-3 rounded-lg bg-surface-container-lowest flex items-center justify-between">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-primary-container text-[20px]">credit_card</span>
<span class="font-body-sm text-body-sm font-medium">Pago en línea</span>
</div>
<span class="px-2 py-0.5 rounded bg-tertiary-container/10 text-tertiary-container font-code-sm text-[11px] font-semibold">Inmediato</span>
</div>
<div class="p-3 rounded-lg bg-surface-container-lowest flex items-center justify-between">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-primary-container text-[20px]">receipt</span>
<span class="font-body-sm text-body-sm font-medium">Subir Voucher</span>
</div>
<span class="px-2 py-0.5 rounded bg-surface-container text-on-secondary-fixed font-code-sm text-[11px]">BCP / BBVA</span>
</div>
</div>
</div>
</div>
</div>
</section>
<!-- 5b. Portal del cliente (Sky, Mockup Left, Text Right) -->
<section class="w-full bg-surface-container-low py-[96px]" id="portal-del-cliente">
<div class="max-w-[1200px] mx-auto px-margin grid grid-cols-1 lg:grid-cols-12 gap-space-xl items-center">
<!-- Mockup with Teal/Emerald Branding -->
<div class="lg:col-span-7 order-2 lg:order-1">
<div class="rounded-xl bg-surface-container-lowest shadow-lg overflow-hidden">
<!-- Browser header -->
<div class="h-10 bg-[#004D40] px-4 flex items-center justify-between text-on-primary">
<div class="flex items-center gap-2">
<span class="w-2.5 h-2.5 rounded-full bg-surface-container-lowest/30"></span>
<span class="w-2.5 h-2.5 rounded-full bg-surface-container-lowest/30"></span>
<span class="w-2.5 h-2.5 rounded-full bg-surface-container-lowest/30"></span>
</div>
<span class="font-code-sm text-code-sm font-semibold tracking-wide">clientes.tumarca.pe</span>
<span class="material-symbols-outlined text-[16px]">account_circle</span>
</div>
<div class="p-6 bg-surface-container-lowest flex flex-col gap-4">
<div class="flex items-center justify-between pb-3 bg-surface-container-low p-4 rounded-lg">
<div>
<span class="font-headline-sm text-[18px] font-bold text-on-secondary-fixed">Servidor Cloud Pro #84</span>
<span class="font-body-sm text-[12px] text-tertiary-container font-semibold block">En línea · IP 190.233.45.12</span>
</div>
<a class="px-3.5 py-1.5 rounded-lg bg-[#004D40] text-on-primary font-body-sm text-body-sm font-semibold flex items-center gap-1.5 shadow-sm" href="#">
<span>Ingresar a cPanel</span>
<span class="material-symbols-outlined text-[16px]">open_in_new</span>
</a>
</div>
<!-- Bandwidth & Disk Gauges -->
<div class="grid grid-cols-2 gap-4">
<div class="p-3.5 rounded-lg bg-surface-container-low flex flex-col gap-1.5">
<div class="flex justify-between font-body-sm text-[12px]">
<span class="text-on-surface-variant">Almacenamiento NVMe</span>
<span class="font-code-sm font-bold text-on-secondary-fixed">45.2 / 100 GB</span>
</div>
<div class="w-full h-2.5 bg-surface-variant rounded-full overflow-hidden">
<div class="h-full bg-[#004D40] rounded-full" style="width: 45%;"></div>
</div>
</div>
<div class="p-3.5 rounded-lg bg-surface-container-low flex flex-col gap-1.5">
<div class="flex justify-between font-body-sm text-[12px]">
<span class="text-on-surface-variant">Transferencia mensual</span>
<span class="font-code-sm font-bold text-on-secondary-fixed">1.2 / 5 TB</span>
</div>
<div class="w-full h-2.5 bg-surface-variant rounded-full overflow-hidden">
<div class="h-full bg-[#13A673] rounded-full" style="width: 24%;"></div>
</div>
</div>
</div>
</div>
</div>
</div>
<!-- Text Right -->
<div class="lg:col-span-5 order-1 lg:order-2 flex flex-col items-start gap-4">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">EXPERIENCIA DE MARCA BLANCA</span>
<h3 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Un portal con tu logo, tus colores y tu dominio
        </h3>
<p class="font-body-lg text-body-lg text-secondary">
          Ofrece a tus clientes un panel de autoservicio que parece 100% desarrollado por tu empresa.
        </p>
<div class="flex flex-col gap-2.5 pt-2">
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Servicios, consumo y vencimientos</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Facturas y pagos en línea</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Tickets de soporte integrados</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Acceso directo SSO a cPanel</span>
</div>
</div>
<a class="font-body-md text-body-md font-semibold text-primary-container hover:text-primary flex items-center gap-1 mt-3" href="#portal-del-cliente">
<span>Ver cómo funciona</span>
<span class="text-[18px]">→</span>
</a>
</div>
</div>
</section>
<!-- 5c. Soporte con SLA (White, Text Left, Mockup Right) -->
<section class="w-full bg-surface-container-lowest py-[96px]" id="soporte-y-sla">
<div class="max-w-[1200px] mx-auto px-margin grid grid-cols-1 lg:grid-cols-12 gap-space-xl items-center">
<div class="lg:col-span-5 flex flex-col items-start gap-4">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">ATENCIÓN AL CLIENTE</span>
<h3 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Ningún cliente se queda sin respuesta
        </h3>
<p class="font-body-lg text-body-lg text-secondary">
          Mide tus tiempos de atención y garantiza respuesta oportuna en momentos críticos.
        </p>
<div class="flex flex-col gap-2.5 pt-2">
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Tickets desde correo y WhatsApp</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Tiempos de respuesta por prioridad</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Base de conocimientos para tus clientes</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Notas internas y asignación técnica</span>
</div>
</div>
<a class="font-body-md text-body-md font-semibold text-primary-container hover:text-primary flex items-center gap-1 mt-3" href="#soporte-y-sla">
<span>Ver cómo funciona</span>
<span class="text-[18px]">→</span>
</a>
</div>
<div class="lg:col-span-7">
<div class="rounded-xl bg-surface-container-low p-6 shadow-md flex flex-col gap-3">
<div class="flex items-center justify-between pb-2">
<h4 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Mesa de ayuda &amp; SLA en vivo</h4>
<span class="font-code-sm text-[12px] text-tertiary-container font-semibold">99.8% Cumplimiento</span>
</div>
<!-- Ticket Rows -->
<div class="p-3.5 rounded-lg bg-surface-container-lowest shadow-sm flex items-center justify-between">
<div class="flex flex-col">
<span class="font-body-md text-body-md font-bold text-on-secondary-fixed">#TK-4029 Error de conexión SSL</span>
<span class="font-body-sm text-[12px] text-on-surface-variant">Cliente: Banco Financiero Digital</span>
</div>
<span class="px-2.5 py-1 rounded font-code-sm text-[12px] font-bold bg-error/15 text-error">
              00:12m urgente
            </span>
</div>
<div class="p-3.5 rounded-lg bg-surface-container-lowest shadow-sm flex items-center justify-between">
<div class="flex flex-col">
<span class="font-body-md text-body-md font-bold text-on-secondary-fixed">#TK-4028 Aumento de cuota PHP</span>
<span class="font-body-sm text-[12px] text-on-surface-variant">Cliente: Agro Export Lima</span>
</div>
<span class="px-2.5 py-1 rounded font-code-sm text-[12px] font-bold bg-[#F5A524]/20 text-[#B45309]">
              01:45m media
            </span>
</div>
<div class="p-3.5 rounded-lg bg-surface-container-lowest shadow-sm flex items-center justify-between">
<div class="flex flex-col">
<span class="font-body-md text-body-md font-bold text-on-secondary-fixed">#TK-4026 Consulta migración MX</span>
<span class="font-body-sm text-[12px] text-on-surface-variant">Cliente: Consultoría Minera del Sur</span>
</div>
<span class="px-2.5 py-1 rounded font-code-sm text-[12px] font-bold bg-tertiary-container/15 text-tertiary-container">
              08:20m normal
            </span>
</div>
</div>
</div>
</div>
</section>
<!-- 5d. Mapa de servicios (Sky, Mockup Left, Text Right) -->
<section class="w-full bg-surface-container-low py-[96px]" id="mapa-de-servicios">
<div class="max-w-[1200px] mx-auto px-margin grid grid-cols-1 lg:grid-cols-12 gap-space-xl items-center">
<!-- Mockup Node Diagram -->
<div class="lg:col-span-7 order-2 lg:order-1">
<div class="rounded-xl bg-surface-container-lowest p-6 shadow-md flex flex-col gap-4">
<div class="flex items-center justify-between pb-3 bg-surface-container p-3 rounded-lg">
<div>
<span class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Grupo Retail Lima S.A.C.</span>
<span class="font-code-sm text-[12px] text-on-surface-variant block">RUC 20601294821</span>
</div>
<span class="px-2.5 py-1 rounded bg-tertiary-container/10 text-tertiary-container font-code-sm text-[12px] font-semibold">Todos activos</span>
</div>
<!-- Nodes Flow -->
<div class="flex flex-col gap-2 font-body-sm text-body-sm">
<div class="p-3 rounded-lg bg-surface-container-low flex items-center justify-between">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-primary-container text-[18px]">public</span>
<span class="font-medium text-on-secondary-fixed">Dominio .pe</span>
</div>
<span class="font-code-sm text-[12px] text-secondary">Punto.pe EPP</span>
</div>
<div class="ml-6 pl-4 border-l-2 border-primary-container/30 flex items-center justify-between py-1">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-primary-container text-[18px]">alt_route</span>
<span class="font-medium text-on-secondary-fixed">Cloudflare DNS</span>
</div>
<span class="font-code-sm text-[12px] text-secondary">Anycast Pro</span>
</div>
<div class="ml-12 pl-4 border-l-2 border-primary-container/30 flex items-center justify-between py-1">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-primary-container text-[18px]">memory</span>
<span class="font-medium text-on-secondary-fixed">Servidor VPS</span>
</div>
<span class="font-code-sm text-[12px] text-secondary">Hetzner Cloud CPX31</span>
</div>
<div class="ml-12 pl-4 border-l-2 border-primary-container/30 flex items-center justify-between py-1">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-primary-container text-[18px]">mail</span>
<span class="font-medium text-on-secondary-fixed">Correo Corporativo</span>
</div>
<span class="font-code-sm text-[12px] text-secondary">Google Workspace (15 lic.)</span>
</div>
<div class="ml-12 pl-4 border-l-2 border-primary-container/30 flex items-center justify-between py-1">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-primary-container text-[18px]">verified</span>
<span class="font-medium text-on-secondary-fixed">Certificado SSL</span>
</div>
<span class="font-code-sm text-[12px] text-tertiary-container font-semibold">Let’s Encrypt Auto-renew</span>
</div>
</div>
</div>
</div>
<!-- Text Right -->
<div class="lg:col-span-5 order-1 lg:order-2 flex flex-col items-start gap-4">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">ARQUITECTURA DE CLIENTES</span>
<h3 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Sabe dónde está cada servicio de cada cliente
        </h3>
<p class="font-body-lg text-body-lg text-secondary">
          Visualiza la topología completa de servicios de tus clientes sin perder contraseñas ni registrar hojas de cálculo.
        </p>
<div class="flex flex-col gap-2.5 pt-2">
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Hosting, DNS, correo, SSL y cloud por cliente</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Proveedor de cada componente</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Credenciales en bóveda cifrada</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Historial de cambios auditable</span>
</div>
</div>
<a class="font-body-md text-body-md font-semibold text-primary-container hover:text-primary flex items-center gap-1 mt-3" href="#mapa-de-servicios">
<span>Ver cómo funciona</span>
<span class="text-[18px]">→</span>
</a>
</div>
</div>
</section>
<!-- 5e. Webs conectadas (White, Text Left, Mockup Right) -->
<section class="w-full bg-surface-container-lowest py-[96px]" id="webs-conectadas">
<div class="max-w-[1200px] mx-auto px-margin grid grid-cols-1 lg:grid-cols-12 gap-space-xl items-center">
<div class="lg:col-span-5 flex flex-col items-start gap-4">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">INTEGRACIÓN WORDPRESS</span>
<h3 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Tu web muestra tus precios reales, siempre
        </h3>
<p class="font-body-lg text-body-lg text-secondary">
          Conecta tu sitio web de ventas con el motor de NubeConecta sin tocar código complejo.
        </p>
<div class="flex flex-col gap-2.5 pt-2">
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Plugin para WordPress con 17 bloques</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Precios y planes se actualizan solos</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Buscador de dominios y botón de contratar</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Plantillas de sitio listas para usar</span>
</div>
</div>
<a class="font-body-md text-body-md font-semibold text-primary-container hover:text-primary flex items-center gap-1 mt-3" href="#webs-conectadas">
<span>Ver cómo funciona</span>
<span class="text-[18px]">→</span>
</a>
</div>
<div class="lg:col-span-7">
<div class="rounded-xl bg-surface-container-low p-6 shadow-md flex flex-col gap-4">
<div class="flex items-center justify-between pb-2 bg-surface-container-lowest p-3 rounded-lg">
<div class="flex items-center gap-2">
<span class="w-3 h-3 rounded-full bg-primary-container"></span>
<span class="font-headline-sm text-[15px] font-bold text-on-secondary-fixed">WordPress Editor · Bloques NubeConecta</span>
</div>
<span class="font-code-sm text-[11px] text-tertiary-container font-semibold">API Sincronizada</span>
</div>
<div class="p-4 rounded-lg bg-surface-container-lowest flex flex-col gap-3">
<div class="flex items-center justify-between bg-surface-container-low p-2.5 rounded">
<span class="font-code-sm text-code-sm font-semibold text-primary-container">[hub_planes categoria="cloud"]</span>
<span class="px-2 py-0.5 rounded bg-surface-container text-on-surface-variant text-[11px]">En vivo</span>
</div>
<div class="flex items-center justify-between bg-surface-container-low p-2.5 rounded">
<span class="font-code-sm text-code-sm font-semibold text-primary-container">[hub_buscar_dominio tld=".pe,.com"]</span>
<span class="px-2 py-0.5 rounded bg-surface-container text-on-surface-variant text-[11px]">En vivo</span>
</div>
<div class="flex items-center justify-between bg-surface-container-low p-2.5 rounded">
<span class="font-code-sm text-code-sm font-semibold text-primary-container">[hub_checkout pasarela="culqi,yape"]</span>
<span class="px-2 py-0.5 rounded bg-surface-container text-on-surface-variant text-[11px]">En vivo</span>
</div>
</div>
</div>
</div>
</div>
</section>
<!-- 5f. Asistente con IA (Sky, Mockup Left, Text Right) -->
<section class="w-full bg-surface-container-low py-[96px]" id="asistente-ia">
<div class="max-w-[1200px] mx-auto px-margin grid grid-cols-1 lg:grid-cols-12 gap-space-xl items-center">
<!-- Mockup AI Chat -->
<div class="lg:col-span-7 order-2 lg:order-1">
<div class="rounded-xl bg-surface-container-lowest p-6 shadow-md flex flex-col gap-3 max-w-[520px] mx-auto">
<div class="flex items-center justify-between pb-3 bg-surface-container p-3 rounded-lg">
<div class="flex items-center gap-2">
<span class="w-8 h-8 rounded-full bg-primary-container text-on-primary flex items-center justify-center font-bold text-[14px]">IA</span>
<div>
<span class="font-headline-sm text-[15px] font-bold text-on-secondary-fixed">Asistente de Ventas &amp; Soporte</span>
<span class="font-body-sm text-[11px] text-tertiary-container block font-medium">Entrenado en tu catálogo</span>
</div>
</div>
</div>
<!-- Chat bubble User -->
<div class="self-end bg-surface-container text-on-secondary-fixed font-body-sm text-body-sm p-3 rounded-xl rounded-tr-none max-w-[80%]">
            ¿Qué plan me sirve para una tienda con 300 productos?
          </div>
<!-- Chat bubble AI -->
<div class="self-start bg-surface-container-low text-on-secondary-fixed font-body-sm text-body-sm p-3.5 rounded-xl rounded-tl-none max-w-[90%] flex flex-col gap-2">
<span>Para ese volumen con WooCommerce te recomendamos el <strong>Plan Cloud E-commerce</strong>. Incluye 4 vCPU, NVMe y optimización Redis.</span>
<div class="p-2.5 rounded bg-surface-container-lowest flex items-center justify-between">
<div>
<span class="font-code-sm font-bold text-on-secondary-fixed">Cloud E-commerce</span>
<span class="block font-code-sm text-[12px] text-primary-container">S/ 89/mes</span>
</div>
<button class="px-3 py-1 rounded bg-primary-container text-on-primary font-body-sm text-[12px] font-semibold" type="button">
                Contratar
              </button>
</div>
</div>
</div>
</div>
<!-- Text Right -->
<div class="lg:col-span-5 order-1 lg:order-2 flex flex-col items-start gap-4">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">INTELIGENCIA ARTIFICIAL</span>
<h3 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Un asistente que conoce tus planes y responde 24/7
        </h3>
<p class="font-body-lg text-body-lg text-secondary">
          Reduce el volumen de consultas repetitivas con un agente entrenado exclusivamente con tu catálogo y condiciones.
        </p>
<div class="flex flex-col gap-2.5 pt-2">
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>En tu web y en el portal de clientes</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Responde con tus precios y políticas</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Deriva a un humano cuando hace falta</span>
</div>
<div class="flex items-start gap-2.5 text-on-secondary-fixed font-body-md text-body-md">
<span class="material-symbols-outlined text-tertiary-container text-[20px] mt-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
<span>Límites de uso configurables</span>
</div>
</div>
<a class="font-body-md text-body-md font-semibold text-primary-container hover:text-primary flex items-center gap-1 mt-3" href="#asistente-ia">
<span>Ver cómo funciona</span>
<span class="text-[18px]">→</span>
</a>
</div>
</div>
</section>
<!-- 6. BRAND CUSTOMIZATION -->
<section class="w-full bg-surface-container-lowest py-[96px]">
<div class="max-w-[1200px] mx-auto px-margin flex flex-col gap-12">
<div class="flex flex-col items-center text-center gap-2 max-w-[800px] mx-auto">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">PERSONALIZACIÓN TOTAL</span>
<h2 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Tu marca de principio a fin
        </h2>
<p class="font-body-lg text-body-lg text-on-surface-variant">
          Cero referencias a NubeConecta ante tus clientes. Control absoluto de tu identidad corporativa.
        </p>
</div>
<div class="grid grid-cols-1 lg:grid-cols-12 gap-space-xl items-center">
<!-- Left: Settings panel & live preview -->
<div class="lg:col-span-6 rounded-xl bg-surface-container-low p-6 shadow-md flex flex-col gap-4">
<div class="flex items-center gap-2 border-b border-surface-container pb-3">
<button class="px-3 py-1 rounded bg-surface-container-lowest font-body-sm font-semibold text-on-secondary-fixed shadow-sm" type="button">Logo</button>
<button class="px-3 py-1 rounded text-on-surface-variant hover:text-on-secondary-fixed font-body-sm" type="button">Colores</button>
<button class="px-3 py-1 rounded text-on-surface-variant hover:text-on-secondary-fixed font-body-sm" type="button">Dominio</button>
</div>
<div class="flex items-center justify-between bg-surface-container-lowest p-3 rounded-lg">
<span class="font-body-sm text-body-sm font-medium">Color Primario Corporativo</span>
<div class="flex items-center gap-2">
<span class="w-6 h-6 rounded bg-primary-container inline-block"></span>
<span class="font-code-sm text-code-sm text-on-surface-variant">#2450F0</span>
</div>
</div>
<div class="p-4 rounded-lg bg-surface-container-lowest flex flex-col gap-2">
<span class="font-eyebrow text-eyebrow uppercase text-on-surface-variant">Vista Previa Cliente</span>
<div class="h-12 bg-primary-container rounded-lg px-4 flex items-center justify-between text-on-primary">
<span class="font-headline-sm text-[15px] font-bold tracking-tight">TuLogo.pe</span>
<span class="font-code-sm text-[12px]">portal.tuhosting.pe</span>
</div>
</div>
</div>
<!-- Right: 5 Benefits -->
<div class="lg:col-span-6 flex flex-col gap-4">
<div class="p-4 rounded-lg bg-surface-container-low flex items-start gap-4">
<span class="material-symbols-outlined text-primary-container text-[24px] mt-0.5">verified</span>
<div>
<h4 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Tu marca y tu dominio</h4>
<p class="font-body-sm text-body-sm text-on-surface-variant">URLs personalizadas con certificado SSL automático gratis.</p>
</div>
</div>
<div class="p-4 rounded-lg bg-surface-container-low flex items-start gap-4">
<span class="material-symbols-outlined text-primary-container text-[24px] mt-0.5">corporate_fare</span>
<div>
<h4 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Varias marcas con un solo RUC</h4>
<p class="font-body-sm text-body-sm text-on-surface-variant">Administra marcas independientes para diferentes nichos con la misma razón social.</p>
</div>
</div>
<div class="p-4 rounded-lg bg-surface-container-low flex items-start gap-4">
<span class="material-symbols-outlined text-primary-container text-[24px] mt-0.5">payments</span>
<div>
<h4 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Precios en soles y dólares</h4>
<p class="font-body-sm text-body-sm text-on-surface-variant">Multimoneda nativa con tipo de cambio referencial SUNAT automático.</p>
</div>
</div>
<div class="p-4 rounded-lg bg-surface-container-low flex items-start gap-4">
<span class="material-symbols-outlined text-primary-container text-[24px] mt-0.5">support_agent</span>
<div>
<h4 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Soporte en español</h4>
<p class="font-body-sm text-body-sm text-on-surface-variant">Mesa de ayuda experta disponible en tu misma zona horaria desde Lima.</p>
</div>
</div>
<div class="p-4 rounded-lg bg-surface-container-low flex items-start gap-4">
<span class="material-symbols-outlined text-primary-container text-[24px] mt-0.5">cloud_sync</span>
<div>
<h4 class="font-headline-sm text-[16px] font-bold text-on-secondary-fixed">Respaldo diario de tu información</h4>
<p class="font-body-sm text-body-sm text-on-surface-variant">Backups automáticos cifrados y redundantes para total tranquilidad.</p>
</div>
</div>
</div>
</div>
</div>
</section>
<!-- 7. NUMBERS BAND -->
<section class="w-full bg-on-secondary-fixed py-[96px] text-on-primary">
<div class="max-w-[1200px] mx-auto px-margin">
<div class="grid grid-cols-2 lg:grid-cols-4 gap-8 text-center">
<div class="flex flex-col items-center">
<span class="font-headline-lg text-[64px] font-bold leading-tight">17</span>
<span class="font-body-md text-body-md text-surface-variant mt-2">bloques para tu web</span>
</div>
<div class="flex flex-col items-center">
<span class="font-headline-lg text-[64px] font-bold leading-tight">16</span>
<span class="font-body-md text-body-md text-surface-variant mt-2">pantallas en el portal del cliente</span>
</div>
<div class="flex flex-col items-center">
<span class="font-headline-lg text-[64px] font-bold leading-tight text-[#F5A524]">78</span>
<span class="font-body-md text-body-md text-surface-variant mt-2">indicadores de tu negocio</span>
</div>
<div class="flex flex-col items-center">
<span class="font-headline-lg text-[64px] font-bold leading-tight">2</span>
<span class="font-body-md text-body-md text-surface-variant mt-2">monedas, soles y dólares</span>
</div>
</div>
</div>
</section>
<!-- 8. LOCAL COMPLIANCE -->
<section class="w-full bg-surface-container-low py-[96px]">
<div class="max-w-[1200px] mx-auto px-margin flex flex-col gap-12">
<div class="flex flex-col items-center text-center gap-2 max-w-[800px] mx-auto">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">NORMATIVA LOCAL</span>
<h2 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Hecho para la normativa peruana
        </h2>
<p class="font-body-lg text-body-lg text-on-surface-variant">
          Cumple con todas las exigencias tributarias y legales sin contratar software contable adicional.
        </p>
</div>
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
<div class="p-6 rounded-[14px] bg-surface-container-lowest shadow-md flex flex-col gap-3">
<span class="material-symbols-outlined text-[32px] text-primary-container">receipt_long</span>
<h3 class="font-headline-sm text-[17px] font-bold text-on-secondary-fixed">Facturación electrónica SUNAT</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">Emisión directa de facturas, boletas y notas con validación OSE/SUNAT en tiempo real.</p>
</div>
<div class="p-6 rounded-[14px] bg-surface-container-lowest shadow-md flex flex-col gap-3">
<span class="material-symbols-outlined text-[32px] text-primary-container">menu_book</span>
<h3 class="font-headline-sm text-[17px] font-bold text-on-secondary-fixed">Libro de Reclamaciones virtual</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">Módulo oficial conforme al Código de Protección y Defensa del Consumidor INDECOPI.</p>
</div>
<div class="p-6 rounded-[14px] bg-surface-container-lowest shadow-md flex flex-col gap-3">
<span class="material-symbols-outlined text-[32px] text-primary-container">policy</span>
<h3 class="font-headline-sm text-[17px] font-bold text-on-secondary-fixed">Protección de datos (Ley 29733)</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">Políticas, consentimiento y almacenamiento acorde a la Autoridad Nacional de Datos.</p>
</div>
<div class="p-6 rounded-[14px] bg-surface-container-lowest shadow-md flex flex-col gap-3">
<span class="material-symbols-outlined text-[32px] text-primary-container">account_balance</span>
<h3 class="font-headline-sm text-[17px] font-bold text-on-secondary-fixed">Detracciones y exportación</h3>
<p class="font-body-sm text-body-sm text-on-surface-variant">Gestión de códigos de detracción para hosting e inafectación para clientes del exterior.</p>
</div>
</div>
</div>
</section>
<!-- 9. COMPARISON TABLE -->
<section class="w-full bg-surface-container-lowest py-[96px]">
<div class="max-w-[1200px] mx-auto px-margin flex flex-col gap-12">
<div class="flex flex-col items-center text-center gap-2 max-w-[800px] mx-auto">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">COMPARATIVA</span>
<h2 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Por qué NubeConecta
        </h2>
<p class="font-body-lg text-body-lg text-on-surface-variant">
          Diseñado específicamente para el mercado peruano y la realidad de los proveedores de infraestructura.
        </p>
</div>
<div class="rounded-2xl bg-surface-container-lowest shadow-lg overflow-x-auto">
<table class="w-full text-left border-collapse min-w-[700px]">
<thead>
<tr class="bg-surface-container-low text-on-secondary-fixed">
<th class="p-4 font-headline-sm text-[15px] font-bold">Característica</th>
<th class="p-4 font-headline-sm text-[15px] font-bold bg-surface-container text-primary-container">
<div class="flex items-center gap-2">
<span>NubeConecta</span>
<span class="px-2 py-0.5 rounded text-[11px] font-bold bg-primary-container text-on-primary">Especializado</span>
</div>
</th>
<th class="p-4 font-headline-sm text-[15px] font-bold">Software Internacional (WHMCS/Blesta)</th>
<th class="p-4 font-headline-sm text-[15px] font-bold">Excel + WhatsApp</th>
</tr>
</thead>
<tbody class="divide-y divide-surface-container font-body-sm text-body-sm">
<tr>
<td class="p-4 font-medium text-on-secondary-fixed">Factura electrónica SUNAT</td>
<td class="p-4 bg-surface-container/40 font-semibold text-tertiary-container">✓ Nativo incluido sin costo adicional</td>
<td class="p-4 text-on-surface-variant">✗ Requiere módulo externo costoso</td>
<td class="p-4 text-on-surface-variant">Manual en portal SUNAT</td>
</tr>
<tr>
<td class="p-4 font-medium text-on-secondary-fixed">Precios y cobros en soles (S/)</td>
<td class="p-4 bg-surface-container/40 font-semibold text-tertiary-container">✓ Nativo multimoneda con TC SUNAT</td>
<td class="p-4 text-on-surface-variant">Diseñado solo para USD</td>
<td class="p-4 text-on-surface-variant">Manual</td>
</tr>
<tr>
<td class="p-4 font-medium text-on-secondary-fixed">Portal con tu marca completa</td>
<td class="p-4 bg-surface-container/40 font-semibold text-tertiary-container">✓ Marca blanca 100% en tu dominio</td>
<td class="p-4 text-on-surface-variant">Parcial / branding difícil de quitar</td>
<td class="p-4 text-on-surface-variant">✗ No tiene</td>
</tr>
<tr>
<td class="p-4 font-medium text-on-secondary-fixed">Libro de Reclamaciones INDECOPI</td>
<td class="p-4 bg-surface-container/40 font-semibold text-tertiary-container">✓ Módulo oficial integrado</td>
<td class="p-4 text-on-surface-variant">✗ No existe</td>
<td class="p-4 text-on-surface-variant">✗ No tiene</td>
</tr>
<tr>
<td class="p-4 font-medium text-on-secondary-fixed">Soporte en español local</td>
<td class="p-4 bg-surface-container/40 font-semibold text-tertiary-container">✓ Soporte en Lima en tu zona horaria</td>
<td class="p-4 text-on-surface-variant">Tickets en inglés con demora</td>
<td class="p-4 text-on-surface-variant">Auto-gestión solitaria</td>
</tr>
<tr>
<td class="p-4 font-medium text-on-secondary-fixed">Mapa de servicios por cliente</td>
<td class="p-4 bg-surface-container/40 font-semibold text-tertiary-container">✓ Topología visual integrada</td>
<td class="p-4 text-on-surface-variant">Listas planas inconexas</td>
<td class="p-4 text-on-surface-variant">Hojas desactualizadas</td>
</tr>
<tr>
<td class="p-4 font-medium text-on-secondary-fixed">Asistente con IA de catálogo</td>
<td class="p-4 bg-surface-container/40 font-semibold text-tertiary-container">✓ Entrenado en tus planes</td>
<td class="p-4 text-on-surface-variant">✗ No disponible nativo</td>
<td class="p-4 text-on-surface-variant">✗ No tiene</td>
</tr>
</tbody>
</table>
</div>
</div>
</section>
<!-- 10. TESTIMONIALS -->
<section class="w-full bg-surface-container-low py-[96px]">
<div class="max-w-[1200px] mx-auto px-margin flex flex-col gap-12">
<div class="flex flex-col items-center text-center gap-2 max-w-[800px] mx-auto">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">CASOS DE ÉXITO</span>
<h2 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Proveedores que ya venden con su marca
        </h2>
<p class="font-body-lg text-body-lg text-on-surface-variant">
          Historias de agencias y revendedores que profesionalizaron sus operaciones.
        </p>
</div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-6">
<div class="p-6 rounded-[14px] bg-surface-container-lowest shadow-md flex flex-col justify-between gap-6">
<p class="font-body-md text-body-md text-secondary italic">
            “Eliminamos por completo las horas perdidas emitiendo facturas en el portal de SUNAT y persiguiendo pagos atrasados. Ahora las suspensiones y reactivaciones ocurren de forma 100% desatendida.”
          </p>
<div class="flex items-center gap-3">
<div class="w-10 h-10 rounded-full bg-primary-container text-on-primary flex items-center justify-center font-bold font-headline-sm text-[14px]">MC</div>
<div class="flex flex-col">
<span class="font-body-md font-bold text-on-secondary-fixed">Manuel Chávez</span>
<span class="font-body-sm text-[12px] text-on-surface-variant">Gerente de Operaciones, Empresa de Hosting PE</span>
</div>
</div>
</div>
<div class="p-6 rounded-[14px] bg-surface-container-lowest shadow-md flex flex-col justify-between gap-6">
<p class="font-body-md text-body-md text-secondary italic">
            “Manejamos 3 marcas independientes para diferentes nichos con un solo RUC. Ningún otro software internacional nos permitía esa flexibilidad sin triplicar el costo de licencias.”
          </p>
<div class="flex items-center gap-3">
<div class="w-10 h-10 rounded-full bg-tertiary-container text-on-primary flex items-center justify-center font-bold font-headline-sm text-[14px]">JR</div>
<div class="flex flex-col">
<span class="font-body-md font-bold text-on-secondary-fixed">Jorge Ramos</span>
<span class="font-body-sm text-[12px] text-on-surface-variant">Director de Tecnología, Agencia Digital</span>
</div>
</div>
</div>
<div class="p-6 rounded-[14px] bg-surface-container-lowest shadow-md flex flex-col justify-between gap-6">
<p class="font-body-md text-body-md text-secondary italic">
            “La integración con WordPress y el portal de autoservicio redujeron nuestros tickets de soporte en más de un 60%. Los clientes ven sus consumos y renuevan en soles sin llamarnos.”
          </p>
<div class="flex items-center gap-3">
<div class="w-10 h-10 rounded-full bg-secondary text-on-primary flex items-center justify-center font-bold font-headline-sm text-[14px]">VA</div>
<div class="flex flex-col">
<span class="font-body-md font-bold text-on-secondary-fixed">Víctor Alarcón</span>
<span class="font-body-sm text-[12px] text-on-surface-variant">Fundador, Proveedor Cloud</span>
</div>
</div>
</div>
</div>
</div>
</section>
<!-- 11. PRICING -->
<section class="w-full bg-surface-container-lowest py-[96px]" id="precios">
<div class="max-w-[1200px] mx-auto px-margin flex flex-col gap-12">
<div class="flex flex-col items-center text-center gap-2 max-w-[800px] mx-auto">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">PRECIOS TRANSPARENTES</span>
<h2 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Planes que crecen con tus clientes
        </h2>
<p class="font-body-lg text-body-lg text-on-surface-variant">
          Comienza sin costo de implementación. Escala a medida que aumentas tu cartera.
        </p>
<!-- Toggles: Period & Currency -->
<div class="flex flex-wrap items-center justify-center gap-4 mt-4">
<div class="flex items-center bg-surface-container-low p-1 rounded-xl">
<button class="px-4 py-1.5 rounded-lg bg-surface-container-lowest text-primary-container font-body-sm font-semibold shadow-sm transition-all" id="toggle-mensual" type="button">Mensual</button>
<button class="px-4 py-1.5 rounded-lg text-on-surface-variant hover:text-on-secondary-fixed font-body-sm font-semibold flex items-center gap-1.5 transition-all" id="toggle-anual" type="button">
<span>Anual</span>
<span class="px-1.5 py-0.5 rounded text-[11px] bg-tertiary-container/15 text-tertiary-container font-bold">-20%</span>
</button>
</div>
<div class="flex items-center bg-surface-container-low p-1 rounded-xl font-code-sm text-code-sm">
<button class="px-3 py-1.5 rounded-lg bg-surface-container-lowest text-primary-container font-semibold shadow-sm transition-all" id="currency-soles" type="button">S/</button>
<span class="text-outline-variant px-1">|</span>
<button class="px-3 py-1.5 rounded-lg text-on-surface-variant hover:text-on-secondary-fixed font-semibold transition-all" id="currency-usd" type="button">US$</button>
</div>
</div>
</div>
<!-- 4 Cards -->
{{-- PRICING-WIRE-START: planes reales desde saas_plans; si no hay, cae al diseño estático --}}
@if(!empty($plans) && $plans->isNotEmpty())
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 items-stretch">
    @foreach($plans as $plan)
    @php($featured = $loop->iteration === 2)
    <div class="p-6 rounded-[14px] {{ $featured ? 'bg-surface-container-lowest shadow-xl relative ring-2 ring-primary-container' : 'bg-surface-container-low shadow-sm' }} flex flex-col justify-between">
        @if($featured)<div class="absolute -top-3 left-1/2 -translate-x-1/2 px-3 py-0.5 rounded-full bg-[#F5A524] text-on-secondary-fixed font-eyebrow text-[11px] font-bold tracking-wide">Más elegido</div>@endif
        <div class="flex flex-col gap-4">
            <div><h3 class="font-headline-sm text-headline-sm font-bold text-on-secondary-fixed">{{ $plan->name }}</h3></div>
            <div class="flex items-baseline gap-1">
                <span class="font-display text-[36px] font-bold {{ $featured ? 'text-primary-container' : 'text-on-secondary-fixed' }}">{{ $plan->currency === 'USD' ? 'US$' : 'S/' }} {{ number_format($plan->price_minor / 100, 0) }}</span>
                <span class="font-body-sm text-on-surface-variant">/mes</span>
            </div>
            <div class="flex flex-col gap-2 font-body-sm text-[13px] text-on-secondary-fixed pt-2">
                @if($plan->max_customers)<div class="flex items-center gap-2"><span>✓</span><span>Hasta {{ number_format($plan->max_customers) }} clientes activos</span></div>@endif
                @if($plan->max_services)<div class="flex items-center gap-2"><span>✓</span><span>Hasta {{ number_format($plan->max_services) }} servicios</span></div>@endif
                @if($plan->max_staff_users)<div class="flex items-center gap-2"><span>✓</span><span>{{ $plan->max_staff_users }} usuarios de equipo</span></div>@endif
            </div>
        </div>
        <a href="{{ route('landing.registro') }}" class="mt-6 w-full h-11 rounded-lg {{ $featured ? 'bg-primary-container hover:bg-primary text-on-primary shadow-md' : 'bg-surface-container-lowest hover:bg-surface-container text-on-secondary-fixed shadow-sm' }} font-body-md font-semibold transition-colors inline-flex items-center justify-center">Empezar</a>
    </div>
    @endforeach
</div>
@else
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 items-stretch">
<!-- Inicio -->
<div class="p-6 rounded-[14px] bg-surface-container-low flex flex-col justify-between shadow-sm">
<div class="flex flex-col gap-4">
<div>
<h3 class="font-headline-sm text-headline-sm font-bold text-on-secondary-fixed">Inicio</h3>
<p class="font-body-sm text-[12px] text-on-surface-variant">Para proveedores independientes comenzando su cartera</p>
</div>
<div class="flex items-baseline gap-1">
<span class="price-val font-display text-[36px] font-bold text-on-secondary-fixed" data-s-ano="S/ 87" data-s-mes="S/ 109" data-u-ano="US$ 23" data-u-mes="US$ 29">S/ 109</span>
<span class="font-body-sm text-on-surface-variant">/mes</span>
</div>
<div class="flex flex-col gap-2 font-body-sm text-[13px] text-on-secondary-fixed pt-2">
<div class="flex items-center gap-2"><span>✓</span><span>Hasta 100 clientes activos</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>1 marca white-label</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>Facturación SUNAT</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>Portal del cliente</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>Tickets de soporte</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>2 usuarios de equipo</span></div>
</div>
</div>
<a href="{{ route('landing.registro') }}" class="mt-6 w-full h-11 rounded-lg bg-surface-container-lowest hover:bg-surface-container text-on-secondary-fixed font-body-md font-semibold transition-colors shadow-sm inline-flex items-center justify-center">
            Empezar
          </a>
</div>
<!-- Crecimiento (Featured) -->
<div class="p-6 rounded-[14px] bg-surface-container-lowest shadow-xl flex flex-col justify-between relative ring-2 ring-primary-container">
<div class="absolute -top-3 left-1/2 -translate-x-1/2 px-3 py-0.5 rounded-full bg-[#F5A524] text-on-secondary-fixed font-eyebrow text-[11px] font-bold tracking-wide">
            Más elegido
          </div>
<div class="flex flex-col gap-4">
<div>
<h3 class="font-headline-sm text-headline-sm font-bold text-on-secondary-fixed">Crecimiento</h3>
<p class="font-body-sm text-[12px] text-on-surface-variant">Para agencias en expansión con alto volumen</p>
</div>
<div class="flex items-baseline gap-1">
<span class="price-val font-display text-[36px] font-bold text-primary-container" data-s-ano="S/ 180" data-s-mes="S/ 225" data-u-ano="US$ 47" data-u-mes="US$ 59">S/ 225</span>
<span class="font-body-sm text-on-surface-variant">/mes</span>
</div>
<div class="flex flex-col gap-2 font-body-sm text-[13px] text-on-secondary-fixed pt-2">
<div class="flex items-center gap-2"><span>✓</span><span>Hasta 500 clientes activos</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>3 marcas con 1 solo RUC</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>Plugin para WordPress</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>Asistente con IA de ventas</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>Mapa de servicios topológico</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>5 usuarios de equipo</span></div>
</div>
</div>
<a href="{{ route('landing.registro') }}" class="mt-6 w-full h-11 rounded-lg bg-primary-container hover:bg-primary text-on-primary font-body-md font-semibold transition-colors shadow-md inline-flex items-center justify-center">
            Empezar
          </a>
</div>
<!-- Pro -->
<div class="p-6 rounded-[14px] bg-surface-container-low flex flex-col justify-between shadow-sm">
<div class="flex flex-col gap-4">
<div>
<h3 class="font-headline-sm text-headline-sm font-bold text-on-secondary-fixed">Pro</h3>
<p class="font-body-sm text-[12px] text-on-surface-variant">Para empresas consolidadas y agencias grandes</p>
</div>
<div class="flex items-baseline gap-1">
<span class="price-val font-display text-[36px] font-bold text-on-secondary-fixed" data-s-ano="S/ 300" data-s-mes="S/ 375" data-u-ano="US$ 79" data-u-mes="US$ 99">S/ 375</span>
<span class="font-body-sm text-on-surface-variant">/mes</span>
</div>
<div class="flex flex-col gap-2 font-body-sm text-[13px] text-on-secondary-fixed pt-2">
<div class="flex items-center gap-2"><span>✓</span><span>Hasta 2,000 clientes activos</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>Marcas ilimitadas</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>API REST y Webhooks</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>15 usuarios de equipo</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>Soporte prioritario</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>Backups cada 12 horas</span></div>
</div>
</div>
<a href="{{ route('landing.registro') }}" class="mt-6 w-full h-11 rounded-lg bg-surface-container-lowest hover:bg-surface-container text-on-secondary-fixed font-body-md font-semibold transition-colors shadow-sm inline-flex items-center justify-center">
            Empezar
          </a>
</div>
<!-- Empresa -->
<div class="p-6 rounded-[14px] bg-surface-container-low flex flex-col justify-between shadow-sm">
<div class="flex flex-col gap-4">
<div>
<h3 class="font-headline-sm text-headline-sm font-bold text-on-secondary-fixed">Empresa</h3>
<p class="font-body-sm text-[12px] text-on-surface-variant">Para corporaciones y telecomunicaciones</p>
</div>
<div class="flex items-baseline gap-1">
<span class="font-display text-[32px] font-bold text-on-secondary-fixed">A medida</span>
</div>
<div class="flex flex-col gap-2 font-body-sm text-[13px] text-on-secondary-fixed pt-2">
<div class="flex items-center gap-2"><span>✓</span><span>Más de 2,000 clientes</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>Instalación dedicada privada</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>SLA garantizado por contrato</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>Migración asistida de bases de datos</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>Gerente de cuenta asignado</span></div>
<div class="flex items-center gap-2"><span>✓</span><span>Integraciones bancarias a medida</span></div>
</div>
</div>
<a href="{{ route('landing.registro') }}" class="mt-6 w-full h-11 rounded-lg bg-surface-container-lowest hover:bg-surface-container text-on-secondary-fixed font-body-md font-semibold transition-colors shadow-sm inline-flex items-center justify-center">
            Hablar con ventas
          </a>
</div>
</div>
@endif
{{-- PRICING-WIRE-END --}}
<div class="flex flex-col sm:flex-row items-center justify-between gap-4 pt-4 border-t border-surface-container">
<span class="font-body-sm text-body-sm text-on-surface-variant">Precios referenciales. IGV no incluido.</span>
<a class="font-body-md text-body-md font-semibold text-primary-container hover:text-primary flex items-center gap-1" href="{{ route('landing.precios') }}">
<span>Comparar todos los planes</span>
<span>→</span>
</a>
</div>
</div>
</section>
<!-- 12. FAQ -->
<section class="w-full bg-surface-container-low py-[96px]" id="faq">
<div class="max-w-[1200px] mx-auto px-margin flex flex-col gap-12">
<div class="flex flex-col items-center text-center gap-2 max-w-[800px] mx-auto">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">RESOLUCIÓN DE DUDAS</span>
<h2 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Preguntas frecuentes
        </h2>
<p class="font-body-lg text-body-lg text-on-surface-variant">
          Todo lo que necesitas saber antes de migrar o lanzar tu plataforma.
        </p>
</div>
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
<!-- Q1 (Default open) -->
<div class="faq-item rounded-xl bg-surface-container-lowest p-5 shadow-sm">
<button class="w-full flex items-center justify-between font-headline-sm text-[16px] font-bold text-on-secondary-fixed text-left" type="button">
<span>¿Necesito saber programar?</span>
<span class="material-symbols-outlined text-primary-container faq-chevron transition-transform rotate-180">expand_more</span>
</button>
<div class="faq-body pt-3 font-body-md text-body-md text-secondary">
            No. NubeConecta viene preconfigurado con módulos visuales y asistentes paso a paso. Configuras tus planes y comienzas a vender de inmediato.
          </div>
</div>
<!-- Q2 -->
<div class="faq-item rounded-xl bg-surface-container-lowest p-5 shadow-sm">
<button class="w-full flex items-center justify-between font-headline-sm text-[16px] font-bold text-on-secondary-fixed text-left" type="button">
<span>¿Puedo usar mi propia marca y dominio?</span>
<span class="material-symbols-outlined text-primary-container faq-chevron transition-transform">expand_more</span>
</button>
<div class="faq-body hidden pt-3 font-body-md text-body-md text-secondary">
            Sí. Tus clientes siempre verán tu logo, tus colores institucionales y accederán a través de tu subdominio (ej. panel.tuhosting.pe).
          </div>
</div>
<!-- Q3 -->
<div class="faq-item rounded-xl bg-surface-container-lowest p-5 shadow-sm">
<button class="w-full flex items-center justify-between font-headline-sm text-[16px] font-bold text-on-secondary-fixed text-left" type="button">
<span>¿Emite factura electrónica SUNAT?</span>
<span class="material-symbols-outlined text-primary-container faq-chevron transition-transform">expand_more</span>
</button>
<div class="faq-body hidden pt-3 font-body-md text-body-md text-secondary">
            Sí. Emitimos directamente facturas, boletas y notas de crédito con validación OSE autorizada en tiempo real.
          </div>
</div>
<!-- Q4 -->
<div class="faq-item rounded-xl bg-surface-container-lowest p-5 shadow-sm">
<button class="w-full flex items-center justify-between font-headline-sm text-[16px] font-bold text-on-secondary-fixed text-left" type="button">
<span>¿Con qué proveedores de hosting y dominios se conecta?</span>
<span class="material-symbols-outlined text-primary-container faq-chevron transition-transform">expand_more</span>
</button>
<div class="faq-body hidden pt-3 font-body-md text-body-md text-secondary">
            Integramos cPanel/WHM, Plesk, servidores VPS (Hetzner, DigitalOcean, AWS), registradores de dominios (.pe vía Punto.pe y gTLDs).
          </div>
</div>
<!-- Q5 -->
<div class="faq-item rounded-xl bg-surface-container-lowest p-5 shadow-sm">
<button class="w-full flex items-center justify-between font-headline-sm text-[16px] font-bold text-on-secondary-fixed text-left" type="button">
<span>¿Puedo cobrar en soles y en dólares?</span>
<span class="material-symbols-outlined text-primary-container faq-chevron transition-transform">expand_more</span>
</button>
<div class="faq-body hidden pt-3 font-body-md text-body-md text-secondary">
            Absolutamente. Soportamos multimoneda simultánea y actualizamos el tipo de cambio oficial referencial de SUNAT a diario.
          </div>
</div>
<!-- Q6 -->
<div class="faq-item rounded-xl bg-surface-container-lowest p-5 shadow-sm">
<button class="w-full flex items-center justify-between font-headline-sm text-[16px] font-bold text-on-secondary-fixed text-left" type="button">
<span>¿Cómo paso mis clientes desde Excel u otro sistema?</span>
<span class="material-symbols-outlined text-primary-container faq-chevron transition-transform">expand_more</span>
</button>
<div class="faq-body hidden pt-3 font-body-md text-body-md text-secondary">
            Contamos con importadores guiados por archivo CSV y un servicio de migración asistida gratuita desde WHMCS o planillas Excel.
          </div>
</div>
<!-- Q7 -->
<div class="faq-item rounded-xl bg-surface-container-lowest p-5 shadow-sm">
<button class="w-full flex items-center justify-between font-headline-sm text-[16px] font-bold text-on-secondary-fixed text-left" type="button">
<span>¿Dónde se guardan mis datos?</span>
<span class="material-symbols-outlined text-primary-container faq-chevron transition-transform">expand_more</span>
</button>
<div class="faq-body hidden pt-3 font-body-md text-body-md text-secondary">
            Nuestros servidores cuentan con almacenamiento redundante, cifrado en reposo y cumplimiento estricto con la Ley 29733 de Protección de Datos Personales.
          </div>
</div>
<!-- Q8 -->
<div class="faq-item rounded-xl bg-surface-container-lowest p-5 shadow-sm">
<button class="w-full flex items-center justify-between font-headline-sm text-[16px] font-bold text-on-secondary-fixed text-left" type="button">
<span>¿Qué pasa si cancelo?</span>
<span class="material-symbols-outlined text-primary-container faq-chevron transition-transform">expand_more</span>
</button>
<div class="faq-body hidden pt-3 font-body-md text-body-md text-secondary">
            No hay penalidades ni contratos forzosos. Puedes exportar toda la base de datos de tus clientes y comprobantes fiscales en cualquier momento con 1 clic.
          </div>
</div>
</div>
<div class="text-center pt-2">
<a class="font-body-md text-body-md font-semibold text-primary-container hover:text-primary inline-flex items-center gap-1.5" href="{{ route('landing.ayuda') }}">
<span>Ver el centro de ayuda</span>
<span>→</span>
</a>
</div>
</div>
</section>
<!-- 13. BLOG PREVIEW -->
<section class="w-full bg-surface-container-lowest py-[96px]">
<div class="max-w-[1200px] mx-auto px-margin flex flex-col gap-12">
<div class="flex flex-col items-center text-center gap-2 max-w-[800px] mx-auto">
<span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-[0.08em]">ACTUALIDAD Y GUÍAS</span>
<h2 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed">
          Recursos para hacer crecer tu negocio de hosting
        </h2>
<p class="font-body-lg text-body-lg text-on-surface-variant">
          Artículos técnicos, guías tributarias y mejores prácticas para el mercado peruano.
        </p>
</div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-6">
<!-- Article 1 -->
<div class="rounded-xl bg-surface-container-low overflow-hidden shadow-sm flex flex-col justify-between group hover:shadow-md transition-shadow">
<div>
<!-- Abstract navy/cobalt pattern cover -->
<div class="h-44 bg-gradient-to-br from-on-secondary-fixed via-primary to-primary-container p-6 relative overflow-hidden flex items-end">
<svg class="absolute -right-4 -top-4 w-32 h-32 text-on-primary/10" fill="currentColor" viewbox="0 0 100 100">
<circle cx="50" cy="50" fill="none" r="40" stroke="currentColor" stroke-width="8"></circle>
<path d="M10 50 L90 50 M50 10 L50 90" stroke="currentColor" stroke-width="4"></path>
</svg>
<span class="px-2.5 py-1 rounded bg-surface-container-lowest/90 font-code-sm text-[11px] font-bold text-primary-container tracking-wider">
                TRIBUTARIO
              </span>
</div>
<div class="p-5 flex flex-col gap-2">
<h3 class="font-headline-sm text-[17px] font-bold text-on-secondary-fixed group-hover:text-primary-container transition-colors">
                Cómo emitir factura electrónica por servicios de hosting en Perú
              </h3>
<p class="font-body-sm text-body-sm text-secondary">
                Guía completa sobre códigos de producto SUNAT, validación con operadores OSE autorizados y exoneraciones fiscales.
              </p>
</div>
</div>
<div class="p-5 pt-0 flex items-center justify-between font-body-sm text-[12px] text-on-surface-variant">
<span class="font-medium">Autor: RC</span>
<span>6 min de lectura</span>
</div>
</div>
<!-- Article 2 -->
<div class="rounded-xl bg-surface-container-low overflow-hidden shadow-sm flex flex-col justify-between group hover:shadow-md transition-shadow">
<div>
<div class="h-44 bg-gradient-to-tr from-on-secondary-fixed via-[#0B1A3A] to-primary p-6 relative overflow-hidden flex items-end">
<svg class="absolute -right-4 -top-4 w-32 h-32 text-on-primary/10" fill="currentColor" viewbox="0 0 100 100">
<rect fill="none" height="60" stroke="currentColor" stroke-width="6" width="60" x="20" y="20"></rect>
<rect fill="none" height="40" stroke="currentColor" stroke-width="4" width="40" x="40" y="40"></rect>
</svg>
<span class="px-2.5 py-1 rounded bg-surface-container-lowest/90 font-code-sm text-[11px] font-bold text-primary-container tracking-wider">
                NEGOCIOS
              </span>
</div>
<div class="p-5 flex flex-col gap-2">
<h3 class="font-headline-sm text-[17px] font-bold text-on-secondary-fixed group-hover:text-primary-container transition-colors">
                De revendedor a proveedor con marca propia: guía paso a paso
              </h3>
<p class="font-body-sm text-body-sm text-secondary">
                Cómo construir valor de marca e independencia tecnológica evitando que tus clientes descubran a tu mayorista de origen.
              </p>
</div>
</div>
<div class="p-5 pt-0 flex items-center justify-between font-body-sm text-[12px] text-on-surface-variant">
<span class="font-medium">Autor: LM</span>
<span>6 min de lectura</span>
</div>
</div>
<!-- Article 3 -->
<div class="rounded-xl bg-surface-container-low overflow-hidden shadow-sm flex flex-col justify-between group hover:shadow-md transition-shadow">
<div>
<div class="h-44 bg-gradient-to-bl from-primary via-on-secondary-fixed to-[#0B1A3A] p-6 relative overflow-hidden flex items-end">
<svg class="absolute -right-4 -top-4 w-32 h-32 text-on-primary/10" fill="currentColor" viewbox="0 0 100 100">
<polygon fill="none" points="50,15 90,85 10,85" stroke="currentColor" stroke-width="6"></polygon>
</svg>
<span class="px-2.5 py-1 rounded bg-surface-container-lowest/90 font-code-sm text-[11px] font-bold text-primary-container tracking-wider">
                OPERACIONES
              </span>
</div>
<div class="p-5 flex flex-col gap-2">
<h3 class="font-headline-sm text-[17px] font-bold text-on-secondary-fixed group-hover:text-primary-container transition-colors">
                Cobranza automática: cuándo suspender un servicio sin perder al cliente
              </h3>
<p class="font-body-sm text-body-sm text-secondary">
                Secuencias de avisos preventivos y periodos de gracia que maximizan la recaudación sin deteriorar la relación comercial.
              </p>
</div>
</div>
<div class="p-5 pt-0 flex items-center justify-between font-body-sm text-[12px] text-on-surface-variant">
<span class="font-medium">Autor: DS</span>
<span>6 min de lectura</span>
</div>
</div>
</div>
<div class="text-center pt-2">
<a class="h-11 px-6 rounded-lg bg-surface-container-lowest hover:bg-surface-container-low text-on-secondary-fixed font-body-md font-semibold inline-flex items-center justify-center transition-colors shadow-sm" href="{{ route('landing.blog') }}">
          Ver todos los artículos
        </a>
</div>
</div>
</section>
<!-- 14. FINAL CTA -->
<section class="w-full bg-surface-container-lowest pb-[96px]">
<div class="max-w-[1200px] mx-auto px-margin">
<div class="rounded-3xl bg-on-secondary-fixed p-10 md:p-16 text-on-primary flex flex-col items-center text-center gap-8 shadow-2xl relative overflow-hidden">
<!-- Decorative subtle radial glow -->
<div class="absolute -top-32 left-1/2 -translate-x-1/2 w-96 h-96 bg-primary-container/20 rounded-full blur-3xl pointer-events-none"></div>
<div class="relative z-10 flex flex-col items-center gap-3 max-w-[680px]">
<h2 class="font-display text-[38px] md:text-[50px] font-extrabold tracking-tight leading-tight">
            Lanza tu marca de hosting esta semana
          </h2>
<p class="font-body-lg text-body-lg text-surface-variant max-w-[500px]">
            Prueba NubeConecta 14 días con tu propio catálogo.
          </p>
</div>
<div class="relative z-10 w-full max-w-[620px] flex flex-col sm:flex-row items-center gap-3">
<input class="w-full h-12 px-4 rounded-xl bg-surface-container-lowest text-on-surface font-body-md placeholder:text-on-surface-variant focus:outline-none focus:ring-2 focus:ring-primary-container shadow-inner" placeholder="Tu correo de trabajo" type="email"/>
<button class="w-full sm:w-auto shrink-0 h-12 px-6 rounded-xl bg-primary-container hover:bg-primary text-on-primary font-body-md font-semibold transition-colors shadow-md" type="button">
            Empezar gratis
          </button>
<a class="w-full sm:w-auto shrink-0 h-12 px-5 rounded-xl bg-surface-variant/20 hover:bg-surface-variant/30 text-on-primary font-body-md font-semibold inline-flex items-center justify-center gap-2 transition-colors" href="https://wa.me/51999999999" rel="noopener noreferrer" target="_blank">
<span class="material-symbols-outlined text-[20px]">chat</span>
<span>Hablar con un asesor</span>
</a>
</div>
<span class="relative z-10 font-body-sm text-body-sm text-surface-variant/80">
          Activación inmediata · Sin compromiso · Asistencia en configuración inicial
        </span>
</div>
</div>
</section>
</div>
<script>
  // Dynamic Pricing Switchers
  (function initPricingToggles() {
    let isAnnual = false;
    let currency = 'soles';

    const btnMensual = document.getElementById('toggle-mensual');
    const btnAnual = document.getElementById('toggle-anual');
    const btnSoles = document.getElementById('currency-soles');
    const btnUsd = document.getElementById('currency-usd');
    const priceNodes = document.querySelectorAll('.price-val');

    function updatePrices() {
      priceNodes.forEach(node => {
        let key = '';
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
  })();

  // FAQ Accordion Handlers
  document.querySelectorAll('.faq-item').forEach(item => {
    const button = item.querySelector('button');
    const body = item.querySelector('.faq-body');
    const chevron = item.querySelector('.faq-chevron');

    button.addEventListener('click', () => {
      const isHidden = body.classList.contains('hidden');
      if (isHidden) {
        body.classList.remove('hidden');
        chevron.classList.add('rotate-180');
      } else {
        body.classList.add('hidden');
        chevron.classList.remove('rotate-180');
      }
    });
  });
</script>
