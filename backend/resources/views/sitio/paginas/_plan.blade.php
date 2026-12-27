<article class="plan{{ $plan['featured'] ? ' feat' : '' }}">
    @if($plan['featured'])<span class="tag">Recomendado</span>@endif
    <h3>{{ $plan['name'] }}</h3>
    @if($plan['tagline'])<p class="sub">{{ $plan['tagline'] }}</p>@endif
    <p class="price">{{ $plan['price'] }}@if($plan['period'] !== '') <small>/ {{ $plan['period'] }}</small>@endif</p>
    <p class="note">{{ $plan['tax_included'] ? 'Incluye IGV.' : '' }}{{ $plan['renewal'] ? ' Al renovar: '.$plan['renewal'].'.' : '' }}</p>
    @if($plan['highlights'] !== [])<ul>@foreach($plan['highlights'] as $h)<li>{{ $h }}</li>@endforeach</ul>@else<div style="height:22px"></div>@endif
    {{-- Con la venta activa abre la compra aquí mismo; si no, lleva al contacto. --}}
    <a class="b{{ $plan['featured'] ? '' : ' o' }}" href="{{ $link('contacto', ['plan' => $plan['code']]) }}" @if($plan['code'] !== '') data-hub-comprar="{{ $plan['code'] }}" @endif aria-label="Contratar {{ $plan['name'] }}">Contratar</a>
</article>
