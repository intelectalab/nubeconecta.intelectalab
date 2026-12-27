@extends('sitio.paginas.marco')
@section('title', $document->title)
@section('body')
{{-- El cuerpo llega saneado del sistema (RN-WCN-020). --}}
<section><div class="w text"><h1 style="font-size:clamp(30px,5vw,46px)">{{ $document->title }}</h1><p class="lead">Versión {{ $document->version_label }}@if($document->effective_at), vigente desde el {{ \Carbon\CarbonImmutable::parse($document->effective_at)->format('d/m/Y') }}@endif</p>{!! $document->body !!}</div></section>
@endsection
