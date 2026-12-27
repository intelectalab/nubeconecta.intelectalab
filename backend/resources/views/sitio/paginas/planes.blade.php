@extends('sitio.paginas.marco')
@section('title', $category['name'] ?? ($d['planes']['titulo'] ?? 'Planes'))
@section('body')
<section><div class="w">
    <h1 style="font-size:clamp(32px,5vw,50px)">{{ $category['name'] ?? ($t('planes', 'titulo') ?: 'Planes') }}</h1>
    @if($t('planes', 'nota') !== '')<p class="lead">{{ $t('planes', 'nota') }}</p>@endif
    <div style="height:30px"></div>
    @if($categories === [])<p class="panel">Escríbanos y le recomendamos un plan. <a href="{{ $link('contacto') }}">Ir a contacto</a></p>@endif
    @if(count($categories) > 1)<nav class="tabs" aria-label="Tipos de servicio">@if($category)<a href="{{ $link('planes') }}">Todos</a>@else<a href="{{ $link('planes') }}" aria-current="page">Todos</a>@endif @foreach($categories as $cat)<a href="{{ $link('planes/'.$cat['code']) }}" @if(($category['code'] ?? '') === $cat['code']) aria-current="page" @endif>{{ $cat['name'] }}</a>@endforeach</nav>@endif
    @foreach($category ? [$category] : $categories as $cat)
        @php $asked = (string) request()->query('ciclo', ''); $cycle = $category && isset($cat['cycles'][$asked]) ? $asked : (isset($cat['cycles']['annual']) ? 'annual' : array_key_first($cat['cycles'])); @endphp
        @if(! $category)<h2 style="font-size:27px;margin:{{ $loop->first ? '8px' : '52px' }} 0 20px">{{ $cat['name'] }}</h2>@endif
        @if($category && count($cat['cycles']) > 1)<nav class="tabs" aria-label="Forma de pago">@foreach($cat['cycles'] as $k => $label)<a href="{{ $link('planes/'.$cat['code'], ['ciclo' => $k]) }}" @if($k === $cycle) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>@endif
        <div class="plans">@foreach($cat['plans'] as $plan)@if($plan['cycle'] === $cycle)@include('sitio.paginas._plan')@endif @endforeach</div>
        @if(! $category && count($cat['cycles']) > 1)<p class="lead"><a href="{{ $link('planes/'.$cat['code']) }}">Ver otras formas de pago</a></p>@endif
    @endforeach
</div></section>
@endsection
