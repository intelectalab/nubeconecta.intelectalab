@extends('sitio.paginas.marco')
@section('title', 'Libro de Reclamaciones')
@section('body')
<section><div class="w" style="max-width:760px"><h1 style="font-size:clamp(30px,5vw,46px)">Libro de Reclamaciones</h1><p class="lead">Conforme al Código de Protección y Defensa del Consumidor, este establecimiento cuenta con un Libro de Reclamaciones a su disposición.</p><div class="panel" style="margin-top:26px;background:#fff;color:#1f2430;--hub-color-texto:#1f2430">@if($widget)<div data-hub-block="libro-reclamaciones"></div>@else<p>La hoja de reclamación aparecerá aquí al publicar.</p>@endif</div></div></section>
@endsection
