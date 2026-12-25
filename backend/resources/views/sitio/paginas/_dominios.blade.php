<div class="panel" style="background:#fff;color:#1f2430;--hub-color-texto:#1f2430;--link:#1f2430">
@if($widget)<div data-hub-block="whois" data-tlds="{{ implode(',', $extensions) }}" data-titulo="¿Qué dominio busca?"><a href="{{ $link('contacto') }}">Escríbanos para consultar su dominio</a></div>
@else<p>El buscador de dominios aparecerá aquí al publicar.</p>@endif
</div>
<p class="lead" style="font-size:15px">Extensiones: {{ implode(', ', array_map(fn ($e) => '.'.$e, $extensions)) }}</p>
