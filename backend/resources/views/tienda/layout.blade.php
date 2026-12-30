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
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Tienda') · {{ $b['name'] ?? 'NubeConecta' }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/tienda/store.css?v=1">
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

            <nav class="topnav">
                <a href="{{ $b['store_url'] ?? '#' }}" class="active">Tienda</a>
                <a href="{{ $b['portal_url'] ?? '#' }}">Mis servicios</a>
                <a href="{{ $b['portal_url'] ?? '#' }}">Facturas</a>
                <a href="{{ $b['support_url'] ?? '#' }}">Soporte</a>
            </nav>

            @isset($cart)
            <a class="cartpill" href="{{ $cartUrl ?? '#' }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M4 5h2l1.6 10h9.8L20 8H7"/><circle cx="9" cy="19" r="1.4"/><circle cx="17" cy="19" r="1.4"/></svg>
                <span class="count tnum">{{ $cart['count'] ?? 0 }}</span>
                <span class="tnum">{{ $cart['total'] ?? '' }}</span>
            </a>
            @endisset
        </div>
    </header>

    {{-- Stepper --}}
    <div class="stepper">
        <div class="wrap">
            @foreach($steps as $i => $s)
                <div class="step {{ $i < $active ? 'done' : ($i === $active ? 'active' : '') }}">
                    <span class="dot">@if($i < $active)<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" width="13" height="13"><path d="m5 12 4 4 10-10"/></svg>@else{{ $i }}@endif</span>
                    <span class="st"><span class="t">{{ $s['t'] }}</span><span class="c">{{ $s['c'] }}</span></span>
                </div>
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

    {{-- Token CSRF: la tienda vive en el host del inquilino (dominio stateful de Sanctum),
         así que las mutaciones del API público del carrito/checkout, al ser mismo-origen,
         requieren el token. Se envía como X-XSRF-TOKEN en cada POST/PATCH/DELETE. --}}
    <script>window.HUB_CSRF = @json(csrf_token());
    window.hubFetch = function (method, url, body) {
        var h = { 'Accept': 'application/json', 'X-CSRF-TOKEN': window.HUB_CSRF };
        if (body) { h['Content-Type'] = 'application/json'; }
        return fetch(url, { method: method, headers: h, body: body ? JSON.stringify(body) : undefined, credentials: 'same-origin' });
    };</script>
    @stack('scripts')
</body>
</html>
