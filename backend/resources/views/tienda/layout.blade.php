{{--
  Layout de la tienda servida por el Hub (superficie del carrito).
  Recibe del controlador:
    $brand = ['name','tag','logo_url','primary','deep_navy','support_email','phone','hours','country']
    $currency, $step (1..6), $cart = ['count'=>int,'total'=>string] (opcional)
  Sin scripts de terceros (CLAUDE.md regla #5). Textos en español (voz del brief).
--}}
@php
    $steps = [
        1 => ['t' => 'Catálogo', 'c' => 'P-WCN-11'],
        2 => ['t' => 'Configurar', 'c' => 'P-ORD-08'],
        3 => ['t' => 'Carrito', 'c' => 'P-ORD-08'],
        4 => ['t' => 'Cuenta', 'c' => 'P-ORD-09'],
        5 => ['t' => 'Pago', 'c' => 'P-ORD-10'],
        6 => ['t' => 'Confirmación', 'c' => 'P-ORD-11'],
    ];
    $active = $step ?? 3;
    $b = $brand ?? [];
    $primary = $b['primary'] ?? '#0F5FA8';
    $navy = $b['deep_navy'] ?? '#0B2239';
    // Pasos a los que se puede volver (solo hacia atrás): Catálogo y Carrito son
    // anclas seguras disponibles en toda la superficie. Un paso con URL es un enlace.
    $stepUrls = [
        1 => $b['store_url'] ?? null,
        2 => $configurarUrl ?? null,
        3 => $cartUrl ?? null,
    ];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Tienda') · {{ $b['name'] ?? 'NubeConecta' }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/tienda/store.css?v=4">
    <style>:root{ --primary: {{ $primary }}; --deep-navy: {{ $navy }}; }</style>
    @stack('head')
</head>
<body>
    {{-- Barra de utilidad --}}
    <div class="utilitybar">
        <div class="wrap">
            <div class="ub-left">
                @if(!empty($b['support_email']))
                <span class="ub-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                    {{ $b['support_email'] }}
                </span>
                @endif
                @if(!empty($b['phone']))
                <span class="ub-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L20 13l-2 4h-1A13 13 0 0 1 5 5z"/></svg>
                    {{ $b['phone'] }}@if(!empty($b['hours'])) · {{ $b['hours'] }}@endif
                </span>
                @endif
            </div>
            <div class="ub-right">
                <span>{{ $b['country'] ?? 'Perú' }} ({{ $currency ?? 'PEN' }})</span>
            </div>
        </div>
    </div>

    {{-- Cabecera --}}
    <header class="masthead">
        <div class="wrap">
            <a class="brand" href="{{ $b['home_url'] ?? '/' }}">
                <span class="logo">
                    @if(!empty($b['logo_url']))
                        <img src="{{ $b['logo_url'] }}" alt="{{ $b['name'] ?? '' }}">
                    @else
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M7 18a4 4 0 0 1 0-8 5 5 0 0 1 9.6-1.5A3.5 3.5 0 0 1 18 18z"/></svg>
                    @endif
                </span>
                <span class="names">
                    <span class="bname">{{ $b['name'] ?? 'NubeConecta' }}</span>
                    @if(!empty($b['tag']))<span class="btag">{{ $b['tag'] }}</span>@endif
                </span>
            </a>

            {{-- Checkout: sin menú de portal ni pill de carrito (el stepper y el
                 resumen ya indican el estado). El comprador vuelve con el stepper. --}}
        </div>
    </header>

    {{-- Stepper: los pasos ya completados enlazan hacia atrás para modificar. --}}
    <div class="stepper">
        <div class="wrap">
            @foreach($steps as $i => $s)
                @php $back = $i < $active && !empty($stepUrls[$i] ?? null); @endphp
                <{{ $back ? 'a' : 'div' }} @if($back)href="{{ $stepUrls[$i] }}"@endif class="step {{ $i < $active ? 'done' : ($i === $active ? 'active' : '') }} {{ $back ? 'back' : '' }}">
                    <span class="dot">@if($i < $active)<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" width="13" height="13"><path d="m5 12 4 4 10-10"/></svg>@else{{ $i }}@endif</span>
                    <span class="st"><span class="t">{{ $s['t'] }}</span><span class="c">{{ $s['c'] }}</span></span>
                </{{ $back ? 'a' : 'div' }}>
            @endforeach
        </div>
    </div>

    <main>
        <div class="wrap">
            @yield('content')
        </div>
    </main>

    <footer class="foot">
        <div class="wrap">
            <span>© {{ date('Y') }} {{ $b['name'] ?? 'NubeConecta' }}. Comprobantes electrónicos SUNAT.</span>
            <span class="flinks">
                @if(!empty($b['terms_url']))<a href="{{ $b['terms_url'] }}">Términos</a>@endif
                @if(!empty($b['privacy_url']))<a href="{{ $b['privacy_url'] }}">Privacidad</a>@endif
                @if(!empty($b['refunds_url']))<a href="{{ $b['refunds_url'] }}">Reembolsos</a>@endif
                @if(!empty($b['complaints_url']))<a href="{{ $b['complaints_url'] }}">Libro de Reclamaciones</a>@endif
            </span>
        </div>
    </footer>

    {{-- Base compartida (hubFetch + token CSRF por <meta>). Externo: el CSP de prod
         (script-src 'self') bloquea el JS inline; se sirve desde el mismo origen. --}}
    <script src="/tienda/store.js?v=2"></script>
    @stack('scripts')
</body>
</html>
