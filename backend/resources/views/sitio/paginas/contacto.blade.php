@extends('sitio.paginas.marco')
@section('title', 'Contacto')
@section('body')
<section><div class="w two">
    <div><h1 style="font-size:clamp(32px,5vw,50px);margin-bottom:28px">{{ $t('contacto', 'titulo') ?: 'Contacto' }}</h1>
        <dl>@foreach(['email' => 'Correo', 'telefono' => 'Teléfono', 'direccion' => 'Dirección', 'horario' => 'Horario'] as $k => $label)@if($t('contacto', $k) !== '')<div><dt>{{ $label }}</dt><dd class="pre">@if($k === 'email')<a href="mailto:{{ $t('contacto', $k) }}">{{ $t('contacto', $k) }}</a>@elseif($k === 'telefono')<a href="tel:{{ preg_replace('/[^0-9+]/', '', $t('contacto', $k)) }}">{{ $t('contacto', $k) }}</a>@else{{ $t('contacto', $k) }}@endif</dd></div>@endif @endforeach</dl></div>
    <div class="panel" style="background:#fff;color:#1f2430;--hub-color-texto:#1f2430"><h2 style="font-size:22px;margin-bottom:18px">Envíenos un mensaje</h2>@if($widget)<div data-hub-block="formulario" data-codigo="contacto"></div>@else<p>El formulario aparecerá aquí al publicar.</p>@endif</div>
</div></section>
@endsection
