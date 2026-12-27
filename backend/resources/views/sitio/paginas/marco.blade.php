@php
    $wa = preg_replace('/\D+/', '', $t('contacto', 'whatsapp'));
    $wa = strlen($wa) === 9 && $wa[0] === '9' ? '51'.$wa : $wa;
    $style = $design['estilo'] ?? 'claro';
    $about = $t('nosotros', 'texto') !== '';
    $nav = array_filter(['planes' => 'Planes', 'dominios' => $showDomains ? 'Dominios' : null, 'nosotros' => $about ? 'Nosotros' : null, 'contacto' => 'Contacto']);
    $seo = $t('buscadores', 'descripcion') ?: $t('portada', 'subtitulo');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@hasSection('title')@yield('title') | {{ $brand }}@else{{ $t('buscadores', 'titulo') ?: $brand }}@endif</title>
    @if($seo !== '')<meta name="description" content="{{ \Illuminate\Support\Str::limit($seo, 155) }}">@endif
    @if($canonical)<link rel="canonical" href="{{ $canonical }}"><meta property="og:url" content="{{ $canonical }}">@endif
    <meta property="og:title" content="{{ $t('buscadores', 'titulo') ?: $brand }}"><meta property="og:type" content="website">
    @if($canonical && ($img('portada', 'imagen') ?? $img('marca', 'logo')))<meta property="og:image" content="{{ preg_replace('#^(https?://[^/]+).*#', '$1', $canonical).($img('portada', 'imagen') ?? $img('marca', 'logo')) }}">@endif
    <style>
        :root{--p:{{ $c['primary'] }};--pf:{{ $c['pfg'] }};--a:{{ $c['accent'] }};--af:{{ $c['bestAccentFg'] }};--bg:{{ $c['bg'] }};--fg:{{ $c['fg'] }};--soft:{{ $c['soft'] }};--line:{{ $c['line'] }};--mut:{{ $c['mut'] }};--card:{{ $dark ? $c['soft'] : $c['bg'] }};
            --link:{{ $dark ? $c['fg'] : $c['primary'] }};--r:{{ ['claro' => '10px', 'oscuro' => '14px', 'suave' => '22px', 'editorial' => '0px'][$style] ?? '10px' }};
            --hub-color-primario:var(--p);--hub-color-texto:var(--fg);--hub-radio:var(--r);--hub-fuente:var(--f);--f:{!! $c['font'] !!}}
        *{box-sizing:border-box;margin:0;padding:0}
        html{scroll-behavior:smooth}
        body{font-family:var(--f);color:var(--fg);background:var(--bg);line-height:1.6;font-size:17px;-webkit-font-smoothing:antialiased}
        a{color:var(--link)} h1,h2,h3{line-height:1.15;letter-spacing:-.02em;text-wrap:balance}
        a:focus-visible,summary:focus-visible,button:focus-visible{outline:3px solid var(--a);outline-offset:3px;border-radius:4px}
        .w{width:min(1120px,100% - 40px);margin-inline:auto}
        .skip{position:absolute;left:-999px}.skip:focus{left:12px;top:12px;background:var(--bg);padding:10px;z-index:30}
        .pv{background:var(--a);color:var(--af);text-align:center;padding:8px 16px;font-size:14px;font-weight:700}
        .top{position:sticky;top:0;background:var(--bg);border-bottom:1px solid var(--line);z-index:20}
        .top .w{display:flex;align-items:center;gap:8px 26px;min-height:70px;flex-wrap:wrap;padding-block:10px}
        .mark{font-weight:800;font-size:21px;letter-spacing:-.02em;text-decoration:none;color:var(--fg);margin-right:auto}
        .mark img{display:block;max-height:46px;max-width:220px;width:auto;height:auto} .oscuro .mark img{background:#fff;border-radius:8px;padding:5px 9px}
        .foto{display:block;width:100%;object-fit:cover;border-radius:var(--r)} .split .foto{aspect-ratio:7/6} .ancha{aspect-ratio:16/7;margin-top:44px}
        .top nav{display:flex;gap:4px 22px;flex-wrap:wrap}
        .top nav a{color:var(--mut);text-decoration:none;font-size:15.5px;font-weight:600;padding:6px 0;border-bottom:2px solid transparent}
        .top nav a:hover,.top nav a[aria-current]{color:var(--fg);border-color:var(--p)}
        .b{display:inline-flex;align-items:center;justify-content:center;min-height:46px;padding:10px 22px;border-radius:var(--r);font-weight:700;font-size:16px;text-decoration:none;border:2px solid var(--p);background:var(--p);color:var(--pf);cursor:pointer}
        .b:hover{filter:brightness(1.08)} .b.o{background:transparent;color:inherit;border-color:currentColor} .b.s{min-height:42px;padding:7px 16px;font-size:15px}
        .hero{padding:clamp(52px,8vw,104px) 0}
        .hero h1{font-size:clamp(34px,5.6vw,60px);font-weight:800} .hero p{font-size:clamp(17px,2vw,20px);margin-top:20px;max-width:54ch;color:var(--mut)}
        .acts{display:flex;gap:12px;flex-wrap:wrap;margin-top:32px}
        .split{display:grid;grid-template-columns:1.15fr .85fr;gap:clamp(28px,5vw,72px);align-items:center} .split svg{width:100%;height:auto;max-width:420px;justify-self:end}
        .centered{text-align:center} .centered h1,.centered p{margin-inline:auto} .centered h1{max-width:17ch} .centered .acts{justify-content:center}
        .band{background:var(--p);color:var(--pf)} .band p{color:inherit;opacity:.92} .band .b{background:var(--a);border-color:var(--a);color:var(--af)} .band .b.o{background:transparent;color:inherit;border-color:currentColor}
        .suave .hero{background:var(--soft);border-radius:0 0 48px 48px}
        .oscuro .hero{background:radial-gradient(900px 420px at 82% 8%,color-mix(in srgb,var(--p) 34%,transparent),transparent 70%)}
        .oscuro .b{color:var(--pf)} .oscuro .b.o{color:var(--fg)}
        section{padding:clamp(48px,7vw,88px) 0} section.alt{background:var(--soft)} .oscuro section.alt{background:transparent;border-block:1px solid var(--line)}
        h2{font-size:clamp(27px,3.6vw,40px);font-weight:800} .lead{color:var(--mut);margin-top:12px;max-width:62ch}
        .head{display:flex;justify-content:space-between;align-items:end;gap:12px 32px;flex-wrap:wrap;margin-bottom:34px}
        .adv{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:28px 44px} .adv h3{font-size:19px} .adv p{color:var(--mut);margin-top:6px}
        .adv>div{border-top:3px solid var(--p);padding-top:18px} .suave .adv>div{border:0;background:var(--card);border-radius:var(--r);padding:26px}
        .plans{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,262px),1fr));gap:18px}
        .plan{background:var(--card);border:1px solid var(--line);border-radius:var(--r);padding:26px 24px;display:flex;flex-direction:column}
        .plan.feat{border:2px solid var(--p);padding:25px 23px} .plan .tag{align-self:flex-start;background:var(--a);color:var(--af);font-size:13px;font-weight:700;padding:2px 10px;border-radius:99px;margin-bottom:12px}
        .plan h3{font-size:20px} .plan .sub{color:var(--mut);font-size:15px;margin-top:4px}
        .price{font-size:33px;font-weight:800;letter-spacing:-.03em;margin-top:18px;font-variant-numeric:tabular-nums} .price small{font-size:15px;font-weight:600;color:var(--mut);letter-spacing:0}
        .plan .note{font-size:14px;color:var(--mut)} .plan ul{list-style:none;margin:18px 0 24px;display:grid;gap:9px;font-size:15.5px} .plan li{padding-left:24px;position:relative}
        .plan li::before{content:"";position:absolute;left:2px;top:.42em;width:11px;height:6px;border:solid var(--p);border-width:0 0 2.5px 2.5px;transform:rotate(-45deg)} .oscuro .plan li::before{border-color:var(--a)}
        .plan .b{margin-top:auto}
        .tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:26px} .tabs a{padding:8px 16px;border:1px solid var(--line);border-radius:99px;text-decoration:none;font-weight:600;font-size:15px;color:var(--fg)} .tabs a[aria-current]{background:var(--p);color:var(--pf);border-color:var(--p)}
        .cats{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,240px),1fr));gap:12px;margin-top:26px} .cats a{display:flex;justify-content:space-between;gap:10px;border:1px solid var(--line);border-radius:var(--r);padding:16px 18px;text-decoration:none;font-weight:700;color:var(--fg);background:var(--card)} .cats a:hover{border-color:var(--p)}
        .panel{background:var(--card);border:1px solid var(--line);border-radius:var(--r);padding:clamp(20px,3vw,34px)}
        details{border-bottom:1px solid var(--line)} summary{cursor:pointer;font-weight:700;font-size:18px;padding:20px 0} details p{color:var(--mut);padding-bottom:22px;max-width:70ch}
        .two{display:grid;grid-template-columns:1fr 1fr;gap:clamp(28px,5vw,64px);align-items:start} dl{display:grid;gap:18px} dt{font-size:14.5px;color:var(--mut);font-weight:600} dd{font-weight:600;font-size:18px;overflow-wrap:anywhere}
        .text{max-width:72ch} .text>*+*{margin-top:16px} .text h2{font-size:25px;margin-top:34px} .text h3{font-size:19px} .text ul,.text ol{padding-left:22px} .pre{white-space:pre-line}
        footer{border-top:1px solid var(--line);padding:44px 0;color:var(--mut);font-size:15px} footer .w{display:flex;justify-content:space-between;gap:20px 40px;flex-wrap:wrap} footer nav{display:flex;gap:8px 22px;flex-wrap:wrap} footer a{color:inherit}
        .wa{position:fixed;right:18px;bottom:18px;background:#0b7a43;color:#fff;border-radius:99px;padding:13px 20px;font-weight:700;font-size:15px;text-decoration:none;box-shadow:0 6px 22px rgba(0,0,0,.28);z-index:15}
        @media(max-width:480px){.mark img{max-height:38px;max-width:150px}}
        @media(max-width:800px){.split,.two{grid-template-columns:1fr}.split svg{display:none}.top nav{order:3;width:100%}}
        @media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}}
    </style>
    @if($widget)<script src="{{ $widget['src'] }}" data-hub-key="{{ $widget['key'] }}" data-idioma="es" data-moneda="PEN" @if($widget['terms']) data-condiciones="{{ $widget['terms'] }}" @endif defer></script>@endif
    {!! $codeHead !!}
</head>
<body class="{{ $style }}">
    <a class="skip" href="#contenido">Ir al contenido</a>
    @if($preview)<div class="pv">Vista previa. Los botones de compra y los formularios funcionan al publicar.</div>@endif
    <header class="top"><div class="w">
        <a class="mark" href="{{ $link() }}">@if($img('marca', 'logo'))<img src="{{ $img('marca', 'logo') }}" alt="{{ $brand }}">@else{{ $brand }}@endif</a>
        <nav aria-label="Principal">@foreach($nav as $p => $label)<a href="{{ $link($p) }}" @if($page === $p || str_starts_with($page, $p.'/')) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>
        <a class="b s" href="{{ $portalUrl }}">Área de clientes</a>
    </div></header>
    <main id="contenido">@yield('body')</main>
    <footer><div class="w">
        <span>© {{ date('Y') }} {{ $brand }}@if($t('contacto', 'email') !== '')<br>{{ $t('contacto', 'email') }}@endif @if($t('contacto', 'telefono') !== '')<br>{{ $t('contacto', 'telefono') }}@endif</span>
        <nav aria-label="Información legal">@foreach($legal as $p => $title)<a href="{{ $link($p) }}">{{ $title }}</a>@endforeach<a href="{{ $link('libro-de-reclamaciones') }}">Libro de Reclamaciones</a></nav>
    </div></footer>
    @if($wa !== '')<a class="wa" href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener">Escribir por WhatsApp</a>@endif
    {!! $codeBodyEnd !!}
</body>
</html>
