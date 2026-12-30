@extends('tienda.layout')

@section('title', 'Confirmación')

@section('content')
<div class="conf">

    {{-- ============ HERO por estado ============ --}}
    @if($state === 'success')
        <div class="card">
            <div class="hero ok">
                <span class="halo"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m5 12 4 4 10-10"/></svg></span>
                <h1>Compra recibida</h1>
                <p class="meta">@if($orderNumber)Pedido <span class="mono">{{ $orderNumber }}</span> · @endif{{ $purchaseDate }}</p>
                <p class="lead">Te enviamos el detalle a tu correo. Tu acceso al portal y el comprobante electrónico llegan ahí.</p>
                <div class="acts">
                    <a class="btn btn-primary" href="{{ $brand['portal_url'] }}">Ver mi pedido</a>
                    <a class="btn btn-ghost" href="{{ $brand['portal_url'] }}">Ir a Mis servicios</a>
                </div>
            </div>
        </div>
    @elseif($state === 'pending')
        <div class="card">
            <div class="hero pending">
                <span class="halo"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                <h1>Estamos confirmando tu pago</h1>
                <p class="lead">Puede tardar un momento. Te avisamos por correo apenas se confirme; no es necesario que vuelvas a pagar. Esta página se actualiza sola.</p>
                <div class="acts">
                    <button type="button" class="btn btn-ghost" onclick="window.location.reload()">Actualizar ahora</button>
                </div>
            </div>
        </div>
    @elseif($state === 'review')
        <div class="card">
            <div class="hero review">
                <span class="halo"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                <h1>Tu compra está en revisión</h1>
                <p class="lead">Antes de cobrar, algunas compras pasan por una revisión rápida. Te avisamos por correo el mismo día cuando quede habilitada. No se te ha cobrado nada.</p>
                <div class="acts">
                    <a class="btn btn-ghost" href="{{ $brand['portal_url'] }}">Ir a Mis servicios</a>
                </div>
            </div>
        </div>
    @else
        <div class="card">
            <div class="hero failed">
                <span class="halo"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 6 6 18M6 6l12 12"/></svg></span>
                <h1>El pago no se completó</h1>
                <p class="lead">No se te cobró nada. Tu carrito sigue guardado; puedes intentar el pago de nuevo.</p>
                <div class="acts">
                    <a class="btn btn-primary" href="{{ $payUrl }}">Volver a intentar el pago</a>
                    <a class="btn btn-ghost" href="{{ $cartUrl }}">Volver al carrito</a>
                </div>
            </div>
        </div>
    @endif

    {{-- ============ Qué pasa ahora + Resumen (compra recibida / confirmando) ============ --}}
    @if($state === 'success' || $state === 'pending')
        @php $done = $state === 'success'; @endphp
        <div class="card" style="margin-top:18px">
            <div class="section-head">
                <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                <h2>Qué pasa ahora</h2>
            </div>

            <div class="stepline">
                <div class="sl-k">Pago</div>
                <div class="sl-d">Con tarjeta, el pago se confirma de inmediato.</div>
                <div class="sl-b">@if($done)<span class="pill ok">Confirmado</span>@else<span class="pill run">En curso</span>@endif</div>
            </div>
            <div class="stepline">
                <div class="sl-k">Comprobante SUNAT</div>
                <div class="sl-d">Se emite tu factura o boleta electrónica y se envía a SUNAT.</div>
                <div class="sl-b">@if($done)<span class="pill run">En curso</span>@else<span class="pill wait">Después del pago</span>@endif</div>
            </div>
            <div class="stepline">
                <div class="sl-k">Servicio</div>
                <div class="sl-d">Se activa en un nodo con capacidad disponible.</div>
                <div class="sl-b">@if($done)<span class="pill run">En curso</span>@else<span class="pill wait">Después del pago</span>@endif</div>
            </div>
            @foreach($d['domains'] as $dom)
            <div class="stepline">
                <div class="sl-k">Dominio {{ $dom }}</div>
                <div class="sl-d">Se registra con los datos del titular que indicaste.</div>
                <div class="sl-b">@if($done)<span class="pill run">En curso</span>@else<span class="pill wait">Después del pago</span>@endif</div>
            </div>
            @endforeach
            <div class="stepline">
                <div class="sl-k">Correo de bienvenida</div>
                <div class="sl-d">Con tus accesos al portal y los servidores de nombres.</div>
                <div class="sl-b">@if($done)<span class="pill run">En curso</span>@else<span class="pill wait">Después del pago</span>@endif</div>
            </div>
        </div>

        <div class="card" style="margin-top:18px">
            <div class="section-head">
                <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8M8 11h8M8 15h5"/></svg></span>
                <h2>Resumen de la compra</h2>
            </div>
            @foreach($d['rows'] as $row)
                <div class="conf-line">
                    <span class="cl-ic">
                        @if($row['kind'] === 'domain')
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg>
                        @else
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="7" rx="1.5"/><rect x="3" y="13" width="18" height="7" rx="1.5"/></svg>
                        @endif
                    </span>
                    <div class="cl-m">
                        <div class="n">{{ $row['name'] }}</div>
                        <div class="s">{{ implode(' · ', array_filter(array_merge($row['meta'], [$row['cycle_label']]))) }}</div>
                    </div>
                    <div class="cl-p {{ $row['is_free'] ? 'free' : '' }} tnum">{{ $row['price'] }}</div>
                </div>
            @endforeach
            <div class="conf-total">
                <span class="t">{{ $done ? 'Total pagado' : 'Total a pagar' }} (incl. IGV)</span>
                <span class="v">{{ $d['money']['total'] }}</span>
            </div>
        </div>
    @endif

    {{-- Ayuda --}}
    <div class="card" style="margin-top:18px">
        <div class="helpbar">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 12a8 8 0 0 1 16 0v4a2 2 0 0 1-2 2h-2v-6h4M4 12v4a2 2 0 0 0 2 2h2v-6H4"/></svg>
            <span>¿Necesitas ayuda?
                @if($brand['support_email'])Escríbenos a <a href="mailto:{{ $brand['support_email'] }}">{{ $brand['support_email'] }}</a> o @endif
                abre un ticket desde <a href="{{ $brand['support_url'] }}">Soporte</a>.
            </span>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@if($state === 'pending')
<script>
(function () {
    var API = @json($apiBase);
    var TOKEN = @json($cartToken);
    var SID = @json($sessionId);
    var tries = 0, max = 20;
    var timer = setInterval(function () {
        tries++;
        if (tries > max) { clearInterval(timer); return; }
        fetch(API + '/public/checkout-sessions/' + SID + '?cart_token=' + encodeURIComponent(TOKEN), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (j) {
                var st = j && (j.data ? j.data.status : j.status);
                if (st === 'paid' || st === 'completed' || st === 'manual_review' || st === 'cancelled' || st === 'expired') {
                    clearInterval(timer);
                    window.location.reload();
                }
            })
            .catch(function () {});
    }, 5000);
})();
</script>
@endif
@endpush
