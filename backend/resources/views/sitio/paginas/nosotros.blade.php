@extends('sitio.paginas.marco')
@section('title', $d['nosotros']['titulo'] ?? 'Nosotros')
@section('body')
<section><div class="w text"><h1 style="font-size:clamp(32px,5vw,50px)">{{ $t('nosotros', 'titulo') ?: 'Nosotros' }}</h1>@if($img('nosotros', 'imagen'))<img class="foto ancha" style="margin-top:24px" src="{{ $img('nosotros', 'imagen') }}" alt="">@endif<p class="pre">{{ $t('nosotros', 'texto') }}</p><p><a class="b" href="{{ $link('contacto') }}">Hablar con nosotros</a></p></div></section>
@endsection
