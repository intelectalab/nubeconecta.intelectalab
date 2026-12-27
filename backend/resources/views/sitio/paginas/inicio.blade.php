@extends('sitio.paginas.marco')
@section('body')
@php
    $hero = $design['portada'] ?? 'dividida';
    $first = $categories[0] ?? null;
    $cycle = $first ? (array_key_exists('annual', $first['cycles']) ? 'annual' : array_key_first($first['cycles'])) : null;
    $top = $first ? collect($first['plans'])->where('cycle', $cycle)->sortByDesc('featured')->take(4)->sortBy(fn ($p) => array_search($p, $first['plans'], true))->values()->all() : [];
@endphp
<div class="hero{{ $hero === 'franja' ? ' band' : '' }}"><div class="w {{ $hero === 'centrada' ? 'centered' : ($hero === 'dividida' ? 'split' : '') }}">
    <div>
        <h1>{{ $t('portada', 'titulo') ?: $brand }}</h1>
        @if($t('portada', 'subtitulo') !== '')<p>{{ $t('portada', 'subtitulo') }}</p>@endif
        <div class="acts"><a class="b" href="{{ $link('planes') }}">{{ $t('portada', 'cta_texto') ?: 'Ver planes' }}</a><a class="b o" href="{{ $link('contacto') }}">Hacer una consulta</a></div>
    </div>
    @if($img('portada', 'imagen'))
    <img class="foto{{ $hero === 'dividida' ? '' : ' ancha' }}" src="{{ $img('portada', 'imagen') }}" alt="">
    @elseif($hero === 'dividida')
    <svg viewBox="0 0 420 360" fill="none" aria-hidden="true"><g stroke="{{ $c['line'] }}" stroke-width="2">@foreach([30, 138, 246] as $i => $y)<rect x="30" y="{{ $y }}" width="360" height="86" rx="14" fill="{{ $dark ? $c['soft'] : $c['bg'] }}"/>@endforeach</g>
        @foreach([30, 138, 246] as $i => $y)<circle cx="66" cy="{{ $y + 43 }}" r="8" fill="{{ $i === 1 ? $c['accent'] : $c['primary'] }}"/><rect x="92" y="{{ $y + 28 }}" width="{{ [150, 110, 180][$i] }}" height="10" rx="5" fill="{{ $c['mut'] }}" opacity=".5"/><rect x="92" y="{{ $y + 48 }}" width="{{ [90, 160, 70][$i] }}" height="10" rx="5" fill="{{ $c['mut'] }}" opacity=".25"/>@for($k = 0; $k < 4; $k++)<rect x="{{ 306 + $k * 16 }}" y="{{ $y + 28 }}" width="8" height="30" rx="3" fill="{{ $k <= $i ? $c['primary'] : $c['line'] }}"/>@endfor @endforeach</svg>
    @endif
</div></div>

@if($showDomains)
<section class="alt"><div class="w"><div class="head"><div><h2>{{ $t('dominios', 'titulo') ?: 'Busque su dominio' }}</h2>@if($t('dominios', 'texto') !== '')<p class="lead">{{ $t('dominios', 'texto') }}</p>@endif</div></div>
    @include('sitio.paginas._dominios')
</div></section>
@endif

@if($top !== [])
<section><div class="w">
    <div class="head"><div><h2>{{ $t('planes', 'titulo') ?: 'Elija su plan' }}</h2>@if($t('planes', 'nota') !== '')<p class="lead">{{ $t('planes', 'nota') }}</p>@endif</div><a href="{{ $link('planes') }}">Ver todos los planes</a></div>
    <div class="plans">@foreach($top as $plan)@include('sitio.paginas._plan')@endforeach</div>
    @if(count($categories) > 1)<div class="cats">@foreach($categories as $cat)<a href="{{ $link('planes/'.$cat['code']) }}">{{ $cat['name'] }}<span aria-hidden="true">→</span></a>@endforeach</div>@endif
</div></section>
@endif

@if($pairs('ventajas') !== [])
<section class="alt"><div class="w"><div class="head"><h2>{{ $t('ventajas', 'titulo') ?: 'Lo que recibe' }}</h2></div><div class="adv">@foreach($pairs('ventajas') as $i)<div><h3>{{ $i['titulo'] }}</h3>@if($i['texto'] !== '')<p>{{ $i['texto'] }}</p>@endif</div>@endforeach</div></div></section>
@endif

@if($pairs('preguntas') !== [])
<section><div class="w"><div class="head"><h2>{{ $t('preguntas', 'titulo') ?: 'Preguntas frecuentes' }}</h2></div>@foreach($pairs('preguntas') as $i)<details><summary>{{ $i['titulo'] }}</summary><p>{{ $i['texto'] }}</p></details>@endforeach</div></section>
@endif
@endsection
