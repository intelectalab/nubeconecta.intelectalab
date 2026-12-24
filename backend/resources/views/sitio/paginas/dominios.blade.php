@extends('sitio.paginas.marco')
@section('title', 'Dominios')
@section('body')
<section><div class="w"><h1 style="font-size:clamp(32px,5vw,50px)">{{ $t('dominios', 'titulo') ?: 'Busque su dominio' }}</h1>@if($t('dominios', 'texto') !== '')<p class="lead">{{ $t('dominios', 'texto') }}</p>@endif<div style="height:28px"></div>@include('sitio.paginas._dominios')</div></section>
@endsection
