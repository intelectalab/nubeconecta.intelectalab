@extends('sitio.paginas.marco')
@section('title', 'Página no encontrada')
@section('body')
<section><div class="w"><h1 style="font-size:clamp(32px,5vw,50px)">No encontramos esta página</h1><p class="lead">Puede que la dirección haya cambiado.</p><div class="acts"><a class="b" href="{{ $link() }}">Ir al inicio</a><a class="b o" href="{{ $link('planes') }}">Ver planes</a></div></div></section>
@endsection
