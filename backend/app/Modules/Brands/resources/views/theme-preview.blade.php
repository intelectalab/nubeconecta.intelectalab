@php
    /** Construye la cadena de variables CSS del mock a partir del arreglo de un modo. */
    $vars = static function (array $v): string {
        $map = [
            '--p' => $v['primary'], '--pfg' => $v['pfg'], '--s' => $v['secondary'], '--a' => $v['accent'],
            '--bg' => $v['bg'], '--fg' => $v['fg'], '--soft' => $v['soft'], '--line' => $v['line'],
            '--mut' => $v['mut'], '--font' => $v['font'],
        ];
        $out = '';
        foreach ($map as $k => $val) {
            $out .= $k.':'.$val.';';
        }

        return $out;
    };
    $surfaceLabel = ['portal' => 'Portal del cliente', 'admin' => 'Panel administrativo', 'email' => 'Correo'];
    $surfaceNames = array_map(fn ($s) => $surfaceLabel[$s] ?? $s, $surfaces);
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Vista previa del tema — {{ $brand }}</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: #eef2f8;
            color: #0f172a;
            -webkit-font-smoothing: antialiased;
        }
        .page { max-width: 1040px; margin: 0 auto; padding: 24px 16px 56px; }
        .page-head { margin-bottom: 20px; }
        .page-head h1 { font-size: 20px; margin: 0 0 4px; font-weight: 700; letter-spacing: -0.01em; }
        .page-head p { margin: 0; color: #64748b; font-size: 13px; }
        .badge {
            display: inline-block; margin-left: 8px; padding: 2px 9px; border-radius: 999px;
            font-size: 11px; font-weight: 600; background: #dbe4f5; color: #1e3a8a; vertical-align: 2px;
            text-transform: capitalize;
        }
        .surfaces { color: #475569; font-size: 12px; margin-top: 6px; }
        .cols { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
        @media (max-width: 760px) { .cols { grid-template-columns: 1fr; } }
        .col > h2 {
            font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.06em;
            color: #94a3b8; margin: 0 0 8px;
        }

        /* --- El mock aplica las variables del tema --- */
        .mock {
            border-radius: 14px; overflow: hidden; border: 1px solid rgba(15,23,42,0.1);
            box-shadow: 0 6px 24px rgba(15,23,42,0.08);
            background: var(--bg); color: var(--fg); font-family: var(--font);
        }
        .mock-bar {
            background: var(--p); color: var(--pfg); padding: 11px 16px;
            font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 8px;
        }
        .mock-bar .dot { width: 9px; height: 9px; border-radius: 50%; background: var(--a); }
        .mock-body { display: grid; grid-template-columns: 148px 1fr; min-height: 300px; }
        @media (max-width: 420px) { .mock-body { grid-template-columns: 1fr; } }
        .mock-nav {
            border-right: 1px solid var(--line); padding: 14px 10px; display: flex; flex-direction: column; gap: 3px;
            background: var(--soft);
        }
        .mock-nav .logo { font-weight: 700; font-size: 13px; margin: 0 6px 10px; color: var(--p); }
        .mock-nav a {
            display: block; padding: 7px 10px; border-radius: 8px; font-size: 12.5px;
            color: var(--mut); text-decoration: none;
        }
        .mock-nav a.on { background: var(--p); color: var(--pfg); font-weight: 600; }
        .mock-main { padding: 18px 20px; }
        .mock-main h3 { margin: 0 0 2px; font-size: 17px; font-weight: 700; }
        .mock-main .lead { margin: 0 0 14px; color: var(--mut); font-size: 13px; }
        .mock-main .lead b { color: var(--fg); }
        .btn {
            display: inline-block; background: var(--p); color: var(--pfg); border: 0;
            padding: 9px 16px; border-radius: 9px; font-size: 13px; font-weight: 600;
            font-family: inherit; cursor: pointer;
        }
        .btn.ghost { background: transparent; color: var(--p); border: 1px solid var(--line); margin-left: 8px; }
        .cards { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 16px; }
        .cards .tile {
            border: 1px solid var(--line); border-radius: 10px; padding: 12px 13px; background: var(--bg);
        }
        .cards .tile small { display: block; color: var(--mut); font-size: 11px; margin-bottom: 4px; }
        .cards .tile b { font-size: 16px; }
        .cards .tile.accent { border-left: 3px solid var(--a); }
        .chip {
            display: inline-block; margin-top: 14px; padding: 3px 10px; border-radius: 999px;
            background: var(--soft); border: 1px solid var(--line); color: var(--mut); font-size: 11px;
        }
        .swatches { display: flex; gap: 6px; padding: 12px 16px; border-top: 1px solid var(--line); }
        .swatches i { width: 22px; height: 22px; border-radius: 6px; display: block; border: 1px solid rgba(0,0,0,0.12); }
    </style>
</head>
<body>
    <div class="page">
        <div class="page-head">
            <h1>Vista previa del tema — {{ $brand }}<span class="badge">{{ $status }}</span></h1>
            <p>Así se verán los colores y la tipografía de este tema aplicados a la interfaz.</p>
            <div class="surfaces">Superficies del tema: {{ implode(' · ', $surfaceNames) }}</div>
        </div>

        <div class="cols">
            @foreach (['Claro' => $light, 'Oscuro' => $dark] as $label => $v)
                <section class="col">
                    <h2>{{ $label }}</h2>
                    <div class="mock" style="{{ $vars($v) }}">
                        <div class="mock-bar"><span class="dot"></span>{{ $brand }} · {{ $surfaceNames[0] }}</div>
                        <div class="mock-body">
                            <nav class="mock-nav">
                                <div class="logo">{{ $brand }}</div>
                                <a class="on" href="#">Inicio</a>
                                <a href="#">Mis servicios</a>
                                <a href="#">Facturas</a>
                                <a href="#">Dominios</a>
                                <a href="#">Soporte</a>
                            </nav>
                            <div class="mock-main">
                                <h3>Hola, Mariela</h3>
                                <p class="lead">Tu factura de este mes por <b>S/ 212.40</b> vence el 15.</p>
                                <button class="btn">Pagar ahora</button>
                                <button class="btn ghost">Ver detalle</button>
                                <div class="cards">
                                    <div class="tile accent"><small>Saldo pendiente</small><b>S/ 1,647.28</b></div>
                                    <div class="tile"><small>Servicios activos</small><b>7</b></div>
                                </div>
                                <span class="chip">Soporte prioritario incluido</span>
                            </div>
                        </div>
                        <div class="swatches">
                            <i style="background: var(--p)"></i>
                            <i style="background: var(--s)"></i>
                            <i style="background: var(--a)"></i>
                            <i style="background: var(--bg)"></i>
                            <i style="background: var(--fg)"></i>
                        </div>
                    </div>
                </section>
            @endforeach
        </div>
    </div>
</body>
</html>
