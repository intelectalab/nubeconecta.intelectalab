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
            @if($vps && count($vpsTiers))
            {{-- Elige tu plan (tiers VPS 1→4) --}}
            <div class="card">
                <div class="section-head">
                    <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="4" y="4" width="16" height="16" rx="2"/><path d="M9 9h6v6H9zM2 10v4M22 10v4M10 2h4M10 22h4"/></svg></span>
                    <h2>Elige tu plan</h2>
                </div>
                <div class="card-body">
                    <div class="blocks cols4 tiergrid">
                        @foreach($vpsTiers as $t)
                            @if($t['current'])
                                <div class="blk tierb on" aria-current="true">
                                    <span class="blk-t">{{ $t['name'] }}</span>
                                    <span class="blk-s">{{ $t['vcpu'] }} vCPU · {{ $t['ram'] }} · {{ $t['disk'] }}</span>
                                    <span class="blk-p">desde {{ $t['from_price'] }}</span>
                                </div>
                            @else
                                <a class="blk tierb" href="{{ $t['url'] }}" data-base="{{ $t['url'] }}">
                                    <span class="blk-t">{{ $t['name'] }}</span>
                                    <span class="blk-s">{{ $t['vcpu'] }} vCPU · {{ $t['ram'] }} · {{ $t['disk'] }}</span>
                                    <span class="blk-p">desde {{ $t['from_price'] }}</span>
                                </a>
                            @endif
                        @endforeach
                    </div>
                    <p class="help">Al cambiar de plan conservamos el sistema operativo y la ubicación que elegiste.</p>
                </div>
            </div>
            @endif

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
            @php
                // Color e inicial de cada SO para pintar el bloque como "logo" (sin descargar marcas).
                $osStyle = function (string $name): array {
                    $n = mb_strtolower($name);
                    foreach ([
                        'ubuntu' => '#E95420', 'debian' => '#A80030', 'almalinux' => '#0D73C3',
                        'alma' => '#0D73C3', 'rocky' => '#10B981', 'centos' => '#932279',
                        'fedora' => '#51A2DA', 'windows' => '#0078D4', 'cloudlinux' => '#0B6CB7',
                    ] as $key => $color) {
                        if (str_contains($n, $key)) {
                            return ['color' => $color, 'ini' => mb_strtoupper(mb_substr($name, 0, 1))];
                        }
                    }

                    return ['color' => '#64748B', 'ini' => mb_strtoupper(mb_substr($name, 0, 1))];
                };
            @endphp
            {{-- 2. Especificaciones y tipo de disco --}}
            <div class="card">
                <div class="section-head">
                    <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="7" rx="1.5"/><rect x="3" y="13" width="18" height="7" rx="1.5"/><path d="M7 7.5h.01M7 16.5h.01"/></svg></span>
                    <h2>2. Especificaciones</h2>
                </div>
                <div class="card-body">
                    <div class="specs">
                        <div><span class="sk">vCPU</span><span class="sv" id="spec-vcpu">{{ $vps['vcpu'] }}</span></div>
                        <div><span class="sk">Memoria</span><span class="sv" id="spec-ram">{{ $vps['ram'] }}</span></div>
                        <div><span class="sk">Disco</span><span class="sv">{{ $vps['disk'] }}</span></div>
                        <div><span class="sk">Transferencia</span><span class="sv">{{ $vps['transfer'] }}</span></div>
                        @if($vps['cpu_model'])<div><span class="sk">Procesador</span><span class="sv">{{ $vps['cpu_model'] }}</span></div>@endif
                        <div><span class="sk">Gestión</span><span class="sv">{{ $vps['managed'] ? 'Administrado' : 'Autogestionado' }}</span></div>
                    </div>
                    @if($vpsCfg && count($vpsCfg['disk_types']) > 1)
                        <div class="subhead">Tipo de disco</div>
                        <div class="blocks cols2">
                            @foreach($vpsCfg['disk_types'] as $d)
                                <div class="blk diskb {{ ($vps['disk_type_code'] ?? null) === $d['code'] || (!($vps['disk_type_code']) && $loop->first) ? 'on' : '' }}" data-disk="{{ $d['code'] }}" data-delta="{{ (int) $d['fee_minor'] }}" role="button" tabindex="0">
                                    <span class="blk-ic" style="color:#0f766e"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/></svg></span>
                                    <span class="blk-main"><span class="blk-t">{{ $d['name'] }}</span>@if(!empty($d['note']))<span class="blk-s">{{ $d['note'] }}</span>@endif</span>
                                    @if($d['fee'])<span class="blk-p">+ {{ $d['fee'] }}</span>@endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            {{-- 3. Sistema operativo (bloques con logo) --}}
            <div class="card">
                <div class="section-head">
                    <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg></span>
                    <h2>3. Sistema operativo</h2>
                </div>
                <div class="card-body">
                    @if(count($vps['os_options']))
                        <div class="blocks cols3 osgrid">
                            @foreach($vps['os_options'] as $os)
                                @php $st = $osStyle($os); @endphp
                                <div class="blk osb {{ $loop->first ? 'on' : '' }}" data-os="{{ $os }}" role="button" tabindex="0">
                                    <span class="oslogo" style="background:{{ $st['color'] }}">{{ $st['ini'] }}</span>
                                    <span class="blk-t">{{ $os }}</span>
                                </div>
                            @endforeach
                        </div>
                        <p class="help">Lo instalamos al aprovisionar tu servidor tras el pago.</p>
                    @else
                        <p class="help">Coordinamos el sistema operativo contigo tras la compra.</p>
                    @endif
                </div>
            </div>

            {{-- 4. Ubicación del servidor (bloques con bandera) --}}
            @if($vpsCfg && count($vpsCfg['locations']))
            <div class="card">
                <div class="section-head">
                    <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 21s7-5.6 7-11a7 7 0 1 0-14 0c0 5.4 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg></span>
                    <h2>4. Ubicación del servidor</h2>
                </div>
                <div class="card-body">
                    <div class="blocks cols3 locgrid">
                        @foreach($vpsCfg['locations'] as $lc)
                            <div class="blk locb {{ $vpsCfg['location_default'] === $lc['code'] ? 'on' : '' }}" data-loc="{{ $lc['code'] }}" data-name="{{ $lc['name'] }}" data-delta="{{ (int) $lc['fee_minor'] }}" role="button" tabindex="0">
                                <span class="flag">{{ $lc['flag'] ?? '🏳️' }}</span>
                                <span class="blk-main"><span class="blk-t">{{ $lc['name'] }}</span>@if($lc['fee'])<span class="blk-p">+ {{ $lc['fee'] }}</span>@endif</span>
                            </div>
                        @endforeach
                    </div>
                    <p class="help">Elige el centro de datos más cercano a tus visitantes. Si la ubicación no está disponible en el proveedor, la coordinamos contigo.</p>
                </div>
            </div>
            @endif

            {{-- 5. Recursos y extras (upgrades ficticios + extras reales → se coordinan) --}}
            @if($vpsCfg && (count($vpsCfg['ram']) || count($vpsCfg['cpu']) || count($vpsCfg['extras'])))
            <div class="card">
                <div class="section-head">
                    <span class="sico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M4 7h16M4 12h16M4 17h16"/></svg></span>
                    <h2>5. Recursos y extras</h2>
                    <span class="right">Opcionales</span>
                </div>
                <div class="card-body">
                    @if(count($vpsCfg['ram']))
                        <div class="subhead">Memoria adicional</div>
                        <div class="blocks cols4 resgrid" data-res="ram">
                            <div class="blk resb on" data-code="" data-delta="0" role="button" tabindex="0"><span class="blk-t">Ninguna</span></div>
                            @foreach($vpsCfg['ram'] as $r)
                                <div class="blk resb" data-code="{{ $r['code'] }}" data-delta="{{ (int) $r['fee_minor'] }}" @if(!empty($r['assisted'])) data-assisted="1"@endif role="button" tabindex="0">
                                    <span class="blk-t">{{ $r['label'] }}</span>
                                    @if($r['fee'])<span class="blk-p">+ {{ $r['fee'] }}</span>@elseif(!empty($r['assisted']))<span class="blk-s">Se coordina</span>@endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                    @if(count($vpsCfg['cpu']))
                        <div class="subhead">vCPU adicional</div>
                        <div class="blocks cols4 resgrid" data-res="cpu">
                            <div class="blk resb on" data-code="" data-delta="0" role="button" tabindex="0"><span class="blk-t">Ninguna</span></div>
                            @foreach($vpsCfg['cpu'] as $r)
                                <div class="blk resb" data-code="{{ $r['code'] }}" data-delta="{{ (int) $r['fee_minor'] }}" @if(!empty($r['assisted'])) data-assisted="1"@endif role="button" tabindex="0">
                                    <span class="blk-t">{{ $r['label'] }}</span>
                                    @if($r['fee'])<span class="blk-p">+ {{ $r['fee'] }}</span>@elseif(!empty($r['assisted']))<span class="blk-s">Se coordina</span>@endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                    @if(count($vpsCfg['extras']))
                        <div class="subhead">Extras</div>
                        <div class="blocks cols2">
                            @foreach($vpsCfg['extras'] as $x)
                                <div class="blk extrab" data-extra="{{ $x['code'] }}" data-delta="{{ (int) $x['fee_minor'] }}" @if(!empty($x['assisted'])) data-assisted="1"@endif role="button" tabindex="0">
                                    <span class="blk-chk" aria-hidden="true"></span>
                                    <span class="blk-main"><span class="blk-t">{{ $x['name'] }}</span>@if(!empty($x['note']))<span class="blk-s">{{ $x['note'] }}</span>@endif</span>
                                    @if($x['fee'])<span class="blk-p">+ {{ $x['fee'] }}</span>@elseif(!empty($x['assisted']))<span class="blk-p tag">Se coordina</span>@endif
                                </div>
                            @endforeach
                        </div>
                        <p class="help">Los extras marcados “Se coordina” se activan manualmente tras la compra: creamos una tarea para dejarlos listos.</p>
                    @endif
                </div>
            </div>
            @endif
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
                            <div class="srow"><span class="k">Ubicación</span><span class="v" id="sum-loc" style="font-weight:600">—</span></div>
                            <div class="srow" id="sum-disk-row" style="display:none"><span class="k">Tipo de disco</span><span class="v" id="sum-disk" style="font-weight:600">—</span></div>
                            <div id="sum-extras"></div>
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
        'preselect' => $preselect ?? ['cycle' => null, 'os' => null, 'loc' => null, 'disk' => null],
        'editToken' => $editToken ?? null,
        'editItemId' => $editItemId ?? null,
    ];
@endphp
@push('scripts')
<script type="application/json" id="tienda-data">@json($tiendaData)</script>
<script src="/tienda/configurar.js?v=7"></script>
@endpush
