@extends('tienda.layout')

@section('title', 'Configurar ' . $product['name'])

@section('content')
    <div class="crumbs">
        <a href="{{ $storeUrl }}">Tienda</a><span class="sep">›</span>
        <span>Configurar</span>
    </div>

    <h1 class="page-title">Configurar {{ $product['name'] }} <span class="sku mono" style="font-size:14px;color:var(--muted)">{{ $product['code'] }}</span></h1>
    <p class="page-sub">@if($vps)Revisa las especificaciones, elige el ciclo de facturación y el sistema operativo antes de continuar al carrito.@else Elige el ciclo de facturación, agrega un dominio si lo necesitas y selecciona complementos antes de continuar al carrito.@endif</p>

    <div class="cols">
        <div>
            {{-- 1. Ciclo de facturación --}}
            <div class="card">
                <div class="section-head">
                    <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 9h18M8 3v4M16 3v4"/></svg></span>
                    <h2>1. Ciclo de facturación</h2>
                </div>
                <div class="card-body">
                    <div class="cycles">
                        @foreach($cycles as $c)
                            <div class="cyc {{ $c['id'] === $selectedCycleId ? 'on' : '' }}" data-cycle="{{ $c['id'] }}" data-net="{{ $c['net_minor'] }}" role="button" tabindex="0">
                                <div class="cyn">
                                    <span>{{ $c['label'] }}</span>
                                    @if($c['discount_pct'] > 0)<span class="dchip">−{{ $c['discount_pct'] }} %</span>@endif
                                </div>
                                <div class="cyp tnum">{{ $c['price'] }}</div>
                                <div class="cyr">Renueva {{ $c['renewal'] }}</div>
                            </div>
                        @endforeach
                    </div>
                    <p class="help">Tu cuenta se activa en un nodo con capacidad disponible tras el pago.</p>
                </div>
            </div>

            @if($vps)
            {{-- Especificaciones del VPS (de vps_plan_specs; no editables) --}}
            <div class="card">
                <div class="section-head">
                    <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="7" rx="1.5"/><rect x="3" y="13" width="18" height="7" rx="1.5"/><path d="M7 7.5h.01M7 16.5h.01"/></svg></span>
                    <h2>Especificaciones</h2>
                </div>
                <div class="card-body">
                    <div class="specs">
                        <div><span class="sk">vCPU</span><span class="sv">{{ $vps['vcpu'] }}</span></div>
                        <div><span class="sk">Memoria</span><span class="sv">{{ $vps['ram'] }}</span></div>
                        <div><span class="sk">Disco</span><span class="sv">{{ $vps['disk'] }}</span></div>
                        <div><span class="sk">Transferencia</span><span class="sv">{{ $vps['transfer'] }}</span></div>
                        @if($vps['cpu_model'])<div><span class="sk">Procesador</span><span class="sv">{{ $vps['cpu_model'] }}</span></div>@endif
                        <div><span class="sk">Gestión</span><span class="sv">{{ $vps['managed'] ? 'Administrado' : 'Autogestionado' }}</span></div>
                    </div>
                </div>
            </div>

            {{-- 2. Sistema operativo y ubicación --}}
            <div class="card">
                <div class="section-head">
                    <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg></span>
                    <h2>2. Sistema operativo</h2>
                </div>
                <div class="card-body">
                    @if(count($vps['os_options']))
                        <div class="field full">
                            <label for="vps-os">Elige el sistema operativo</label>
                            <select id="vps-os" class="input">
                                @foreach($vps['os_options'] as $os)<option value="{{ $os }}">{{ $os }}</option>@endforeach
                            </select>
                            <p class="help">Lo instalamos al aprovisionar tu servidor tras el pago.</p>
                        </div>
                    @else
                        <p class="help">Coordinamos el sistema operativo contigo tras la compra.</p>
                    @endif
                    @if($vps['location'])
                        <div class="field full" style="margin-top:12px">
                            <label>Ubicación del centro de datos</label>
                            <p class="help" style="font-weight:600;color:var(--text)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" width="14" height="14" style="vertical-align:-2px"><path d="M12 21s7-5.6 7-11a7 7 0 1 0-14 0c0 5.4 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg> {{ $vps['location'] }}</p>
                        </div>
                    @endif
                </div>
            </div>
            @else
            {{-- 2. Dominio (opcional) --}}
            <div class="card">
                <div class="section-head">
                    <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg></span>
                    <h2>2. Dominio</h2>
                    <span class="right">Opcional</span>
                </div>
                <div class="card-body">
                    <div class="tabs">
                        <button type="button" class="tab on" data-dom="register"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 5v14M5 12h14"/></svg> Registrar nuevo</button>
                        <button type="button" class="tab" data-dom="transfer"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M7 7h11l-3-3M17 17H6l3 3"/></svg> Transferir</button>
                        <button type="button" class="tab" data-dom="existing"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 7h16v12H4zM4 7l8 6 8-6"/></svg> Ya tengo uno</button>
                    </div>

                    <div class="grid2">
                        <div class="field full">
                            <label for="dom-name">Nombre de dominio</label>
                            <div class="domrow">
                                <span class="pre">www.</span>
                                <input type="text" id="dom-name" class="input" placeholder="miempresa.com.pe" autocomplete="off">
                            </div>
                            <p class="help" id="dom-hint">Escribe tu dominio con su extensión. Verificamos la disponibilidad al agregarlo al carrito.</p>
                            <p class="err" id="dom-err" style="display:none"></p>
                        </div>
                        <div class="field" id="years-field">
                            <label for="dom-years">Periodo de registro</label>
                            <select id="dom-years" class="input">
                                <option value="1">1 año</option>
                                <option value="2">2 años</option>
                                <option value="3">3 años</option>
                                <option value="5">5 años</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            {{-- 3. Complementos --}}
            @if(count($addons))
            <div class="card">
                <div class="section-head">
                    <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/></svg></span>
                    <h2>3. Complementos técnicos</h2>
                    <span class="right">Opcionales</span>
                </div>
                <div>
                    @foreach($addons as $a)
                        <label class="addon">
                            <input type="checkbox" class="addon-check" data-pid="{{ $a['product_id'] }}" data-plan="{{ $a['plan_id'] }}" data-net="{{ $a['net_minor'] }}">
                            <span class="am"><span class="n">{{ $a['name'] }}</span></span>
                            <span class="ap">+ {{ $a['price'] }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        {{-- Resumen / preview --}}
        <aside>
            <div class="card summary">
                <div class="card-body">
                    <h2>Resumen del pedido</h2>
                    <p class="scount">{{ $product['name'] }} · <span class="mono">{{ $product['code'] }}</span></p>
                    <div style="margin-top:10px">
                        <div class="srow"><span class="k" id="sum-plan-k">Plan</span><span class="v tnum" id="sum-plan">—</span></div>
                        <div id="sum-addons"></div>
                        @if($vps)
                            <div class="srow"><span class="k">Sistema operativo</span><span class="v" id="sum-os" style="font-weight:600">—</span></div>
                            @if($vps['location'])<div class="srow"><span class="k">Ubicación</span><span class="v" style="font-weight:600">{{ $vps['location'] }}</span></div>@endif
                        @else
                            <div class="srow"><span class="k">Dominio</span><span class="v" id="sum-domain" style="color:var(--muted);font-weight:500">Se calcula al agregar</span></div>
                        @endif
                        <div class="srow sdiv"><span class="k">Subtotal</span><span class="v tnum" id="sum-subtotal">—</span></div>
                        <div class="srow"><span class="k">IGV 18 %</span><span class="v tnum" id="sum-igv">—</span></div>
                    </div>
                    <div class="stotal sdiv">
                        <span class="k">Total del plan (incl. IGV)</span>
                        <span class="v" id="sum-total">—</span>
                    </div>
                    <p class="srenew" id="sum-note">@if($vps)El sistema operativo y los complementos se confirman en el carrito.@else El dominio y los complementos se confirman en el carrito.@endif</p>
                    <div style="display:flex; flex-direction:column; gap:10px">
                        <button type="button" class="btn btn-primary btn-block" id="add-cart">Agregar al carrito</button>
                        <a class="btn btn-ghost btn-block" href="{{ $storeUrl }}">Volver al catálogo</a>
                    </div>
                    <p class="err" id="cfg-err" style="margin-top:12px"></p>
                </div>
            </div>
        </aside>
    </div>
@endsection

@php
    // Array en bloque PHP (no @json([...]) inline): $product['id'] trae corchetes
    // anidados que rompen el parser de directivas de Blade.
    $tiendaData = [
        'apiBase' => $apiBase,
        'brandCode' => $brandCode,
        'currency' => $currency,
        'productId' => $product['id'],
        'carritoUrl' => $carritoUrl,
        'selectedCycleId' => $selectedCycleId,
        'isVps' => $vps !== null,
        'vpsLocation' => $vps['location'] ?? null,
    ];
@endphp
@push('scripts')
<script type="application/json" id="tienda-data">@json($tiendaData)</script>
<script src="/tienda/configurar.js?v=4"></script>
@endpush
