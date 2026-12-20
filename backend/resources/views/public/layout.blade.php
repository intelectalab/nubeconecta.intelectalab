<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'NubeConecta — Plataforma de hosting y cloud con tu marca')</title>
    <meta name="description" content="@yield('meta_description', 'NubeConecta: vende hosting, dominios y cloud con tu propia marca. Facturación SUNAT, cobranza automática, portal del cliente y soporte en un solo sistema.')">

    {{-- Favicon: marca NubeConecta (cuadro azul + nodo "hub") --}}
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="mask-icon" href="/favicon.svg" color="#0056b2">
    <meta name="theme-color" content="#0056b2">

    {{-- Canonical autorreferenciado (host www; apex 301→www) --}}
    <link rel="canonical" href="{{ url()->current() }}">

    {{-- Open Graph --}}
    <meta property="og:type" content="website">
    <meta property="og:title" content="@yield('title', 'NubeConecta')">
    <meta property="og:description" content="@yield('meta_description', 'Vende hosting, dominios y cloud con tu propia marca.')">
    <meta property="og:site_name" content="NubeConecta">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:locale" content="es_PE">
    <meta property="og:image" content="{{ url('/img/logo-nubeconecta.png') }}">

    {{-- Twitter Card --}}
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="@yield('title', 'NubeConecta')">
    <meta name="twitter:description" content="@yield('meta_description', 'Vende hosting, dominios y cloud con tu propia marca.')">
    <meta name="twitter:image" content="{{ url('/img/logo-nubeconecta.png') }}">

    {{-- Datos estructurados Organization + WebSite (JSON-LD). Se genera con json_encode para
         no colisionar con las directivas @ de Blade; Googlebot lo lee aunque la CSP sea estricta
         (no es script ejecutable). --}}
    @php
        $jsonLd = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => url('/') . '#organization',
                    'name' => 'NubeConecta',
                    'url' => url('/'),
                    'logo' => url('/img/logo-nubeconecta.png'),
                    'description' => 'Plataforma de marca blanca para vender hosting, dominios y cloud con tu propia marca: catálogo, facturación electrónica SUNAT, cobranza, portal del cliente y soporte.',
                ],
                [
                    '@type' => 'WebSite',
                    '@id' => url('/') . '#website',
                    'name' => 'NubeConecta',
                    'url' => url('/'),
                    'inLanguage' => 'es',
                    'publisher' => ['@id' => url('/') . '#organization'],
                ],
            ],
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>

    {{-- Fuentes (TODO F4: self-host por rendimiento/privacidad) --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Red+Hat+Display:wght@500;600;700;800&family=Red+Hat+Text:wght@400;500;600;700&family=Red+Hat+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/landing.js'])
    @stack('head')
</head>
<body class="bg-surface font-body-md text-body-md text-on-surface antialiased overflow-x-hidden">
    @include('public.partials.nav')

    <main class="w-full pt-[80px] sm:pt-[120px] bg-surface min-h-[calc(100vh-120px)]">
        <div class="flex flex-col w-full">
            @yield('content')
        </div>
    </main>

    {{-- WhatsApp flotante (número desde config hub.commercial.whatsapp / COMMERCIAL_WHATSAPP) --}}
    <a aria-label="Contactar por WhatsApp" class="fixed bottom-6 right-6 z-40 w-14 h-14 rounded-full bg-on-secondary-fixed hover:bg-primary-container text-on-primary flex items-center justify-center shadow-[0_8px_20px_rgba(11,26,58,0.25)] transition-all duration-200 hover:scale-105 active:scale-95" href="{{ $whatsappUrl ?? ('https://wa.me/'.config('hub.commercial.whatsapp', '51957269431')) }}" rel="noopener noreferrer" target="_blank">
        <span class="material-symbols-outlined text-[28px]">chat</span>
    </a>

    @include('public.partials.footer')
    @include('public.partials.cookie-consent')
    @stack('scripts')
</body>
</html>
