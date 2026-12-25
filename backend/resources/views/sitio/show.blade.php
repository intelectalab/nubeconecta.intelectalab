@php
    /** @var array<string,string> $palette */
    /** @var array<string,array<string,mixed>> $data */
    $portada = $data['portada'] ?? [];
    $servicios = $data['servicios'] ?? [];
    $planes = $data['planes'] ?? [];
    $contacto = $data['contacto'] ?? [];
    $items = is_array($servicios['items'] ?? null) ? $servicios['items'] : [];
    $planItems = is_array($plans ?? null) ? $plans : [];
    $v = fn (array $a, string $k) => is_string($a[$k] ?? null) ? trim($a[$k]) : '';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $brandName }}</title>
    <style>
        :root{
            --primary:{{ $palette['primary'] }}; --pfg:{{ $palette['pfg'] }};
            --accent:{{ $palette['accent'] }}; --bg:{{ $palette['bg'] }}; --fg:{{ $palette['fg'] }};
            --soft:{{ $palette['soft'] }}; --line:{{ $palette['line'] }}; --mut:{{ $palette['mut'] }};
            --font:{!! $palette['font'] !!};
        }
        *{box-sizing:border-box;margin:0;padding:0}
        body{font-family:var(--font);color:var(--fg);background:var(--bg);line-height:1.55}
        .wrap{max-width:1040px;margin:0 auto;padding:0 24px}
        header{position:sticky;top:0;background:var(--bg);border-bottom:1px solid var(--line);z-index:10}
        header .wrap{display:flex;align-items:center;justify-content:space-between;height:64px}
        .mark{font-weight:800;font-size:20px;color:var(--primary);letter-spacing:-.01em}
        nav a{color:var(--mut);text-decoration:none;margin-left:22px;font-size:14px;font-weight:600}
        nav a:hover{color:var(--fg)}
        .hero{background:var(--primary);color:var(--pfg);padding:84px 0}
        .hero h1{font-size:clamp(30px,5vw,52px);font-weight:800;letter-spacing:-.02em;max-width:18ch}
        .hero p{margin-top:18px;font-size:clamp(16px,2vw,20px);max-width:52ch;opacity:.92}
        .cta{display:inline-block;margin-top:28px;background:var(--accent);color:{{ $palette['bestAccentFg'] ?? '#111827' }};
            padding:13px 26px;border-radius:10px;font-weight:700;text-decoration:none;font-size:16px}
        section.block{padding:72px 0}
        h2{font-size:clamp(24px,3vw,34px);font-weight:800;letter-spacing:-.01em;margin-bottom:28px}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:18px}
        .card{border:1px solid var(--line);border-radius:14px;padding:22px;background:var(--soft)}
        .card .n{width:34px;height:34px;border-radius:9px;background:var(--primary);color:var(--pfg);
            display:flex;align-items:center;justify-content:center;font-weight:700;margin-bottom:14px}
        .card p{font-weight:600}
        .nota{color:var(--mut);max-width:60ch}
        .plans{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:18px;margin-top:22px}
        .plan{border:1px solid var(--line);border-radius:14px;padding:24px;background:var(--bg);display:flex;flex-direction:column}
        .plan.feat{border-color:var(--primary);box-shadow:0 0 0 2px var(--primary) inset}
        .plan .badge{display:inline-block;align-self:flex-start;background:var(--accent);color:{{ $palette['bestAccentFg'] ?? '#111827' }};
            font-size:11px;font-weight:800;padding:2px 9px;border-radius:999px;margin-bottom:10px;text-transform:uppercase;letter-spacing:.03em}
        .plan .pname{font-weight:800;font-size:18px}
        .plan .ptag{color:var(--mut);font-size:14px;margin-top:4px;font-weight:600}
        .plan .price{font-size:28px;font-weight:800;margin:16px 0 2px;color:var(--primary)}
        .plan .price small{font-size:14px;color:var(--mut);font-weight:600}
        .plan .pcta{margin-top:auto;padding-top:18px}
        .plan .pcta a{display:inline-block;background:var(--primary);color:var(--pfg);padding:10px 18px;border-radius:9px;font-weight:700;text-decoration:none;font-size:14px}
        .contacto{background:var(--soft);border-top:1px solid var(--line)}
        .contacto .rows{display:grid;gap:10px;margin-top:8px}
        .contacto .rows div{font-weight:600}
        .contacto .lbl{color:var(--mut);font-weight:600;min-width:90px;display:inline-block}
        footer{padding:28px 0;border-top:1px solid var(--line);color:var(--mut);font-size:13px}
        .pvbanner{background:var(--accent);color:#111827;text-align:center;padding:8px;font-size:13px;font-weight:700}
    </style>
    {{-- Bloques de código del revendedor (analítica/píxel/verificación) en <head>. Solo sitio público. --}}
    {!! $codeHead ?? '' !!}
</head>
<body>
    @if($preview)
        <div class="pvbanner">Vista previa — así se verá tu sitio al publicarlo</div>
    @endif

    <header>
        <div class="wrap">
            <span class="mark">{{ $brandName }}</span>
            <nav>
                <a href="#servicios">Servicios</a>
                <a href="#planes">Planes</a>
                <a href="#contacto">Contacto</a>
            </nav>
        </div>
    </header>

    <div class="hero">
        <div class="wrap">
            <h1>{{ $v($portada, 'titulo') ?: $brandName }}</h1>
            @if($v($portada, 'subtitulo'))<p>{{ $v($portada, 'subtitulo') }}</p>@endif
            @if($v($portada, 'cta_texto'))<a class="cta" href="#planes">{{ $v($portada, 'cta_texto') }}</a>@endif
        </div>
    </div>

    @if($v($servicios, 'titulo') || $items !== [])
    <section class="block" id="servicios">
        <div class="wrap">
            <h2>{{ $v($servicios, 'titulo') ?: 'Servicios' }}</h2>
            <div class="grid">
                @foreach($items as $i => $item)
                    @if(is_string($item) && trim($item) !== '')
                        <div class="card"><div class="n">{{ $i + 1 }}</div><p>{{ trim($item) }}</p></div>
                    @endif
                @endforeach
            </div>
        </div>
    </section>
    @endif

    <section class="block" id="planes" style="background:var(--soft);border-top:1px solid var(--line);border-bottom:1px solid var(--line)">
        <div class="wrap">
            <h2>{{ $v($planes, 'titulo') ?: 'Planes' }}</h2>
            @if($v($planes, 'nota'))<p class="nota">{{ $v($planes, 'nota') }}</p>@endif
            @if($planItems !== [])
            <div class="plans">
                @foreach($planItems as $plan)
                    <div class="plan{{ !empty($plan['featured']) ? ' feat' : '' }}">
                        @if(!empty($plan['featured']))<span class="badge">Recomendado</span>@endif
                        <div class="pname">{{ $plan['name'] }}</div>
                        @if(!empty($plan['tagline']))<div class="ptag">{{ $plan['tagline'] }}</div>@endif
                        <div class="price">{{ $plan['price'] }}@if($plan['period'])<small>{{ $plan['period'] }}</small>@endif</div>
                        <div class="pcta"><a href="#contacto">Me interesa</a></div>
                    </div>
                @endforeach
            </div>
            @endif
        </div>
    </section>

    <section class="block contacto" id="contacto">
        <div class="wrap">
            <h2>{{ $v($contacto, 'titulo') ?: 'Contacto' }}</h2>
            <div class="rows">
                @if($v($contacto, 'email'))<div><span class="lbl">Correo</span>{{ $v($contacto, 'email') }}</div>@endif
                @if($v($contacto, 'telefono'))<div><span class="lbl">Teléfono</span>{{ $v($contacto, 'telefono') }}</div>@endif
                @if($v($contacto, 'direccion'))<div><span class="lbl">Dirección</span>{{ $v($contacto, 'direccion') }}</div>@endif
            </div>
        </div>
    </section>

    <footer>
        <div class="wrap">© {{ date('Y') }} {{ $brandName }}</div>
    </footer>
    {{-- Bloques de código del revendedor (chat/scripts) al final de <body>. Solo sitio público. --}}
    {!! $codeBodyEnd ?? '' !!}
</body>
</html>
