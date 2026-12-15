@php
    /** Representación impresa de la cotización. Importes en céntimos, sin flotantes. */
    $money = fn (int $v): string => number_format(intdiv($v, 100), 0, '.', ',').'.'.str_pad((string) ($v % 100), 2, '0', STR_PAD_LEFT);
    $docLabel = fn (?string $t): string => ['ruc' => 'RUC', 'dni' => 'DNI', 'ce' => 'CE', 'passport' => 'PASAPORTE', 'foreign_tax_id' => 'DOC. TRIB. EXTRANJERO', 'other' => 'DOC.'][$t ?? ''] ?? 'DOC.';
    $currencyName = $doc['currency'] === 'USD' ? 'Dólares americanos (USD)' : 'Soles (PEN)';
    $symbol = $doc['currency'] === 'USD' ? 'US$' : 'S/';
    $statusLabel = ['draft' => 'Borrador', 'sent' => 'Enviada', 'accepted' => 'Aceptada', 'rejected' => 'Rechazada', 'expired' => 'Vencida'][$doc['status']] ?? $doc['status'];
    $statusTone = ['accepted' => 'ok', 'sent' => 'info', 'rejected' => 'bad', 'expired' => 'warn', 'draft' => 'mut'][$doc['status']] ?? 'mut';
    $cycleLabel = fn (?string $c): string => ['monthly' => '/mes', 'quarterly' => '/trimestre', 'semiannual' => '/semestre', 'annual' => '/año', 'biennial' => '/2 años', 'triennial' => '/3 años'][$c ?? ''] ?? '';
    $draft = $doc['status'] === 'draft';
@endphp
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Cotización {{ $doc['number'] ?? 'Borrador' }}</title>
<style>
    :root { --ink: #1f2937; --soft: #6b7280; --line: #e5e7eb; --accent: #1f3b63; --accent-soft: #eef2f7; --paper: #ffffff; }
    * { box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 12.5px; line-height: 1.5; color: var(--ink); background: #f3f4f6; margin: 0; padding: 24px; }
    .sheet { max-width: 820px; margin: 0 auto; background: var(--paper); border: 1px solid var(--line); border-top: 5px solid var(--accent); border-radius: 10px; padding: 28px 32px 24px; }
    table.head { width: 100%; border-collapse: collapse; }
    table.head td { vertical-align: top; }
    table.head td.r { text-align: right; }
    .issuer-name { font-size: 17px; font-weight: 700; color: var(--accent); letter-spacing: .2px; }
    .issuer-meta { color: var(--soft); font-size: 11.5px; margin-top: 3px; }
    .docbox { display: inline-block; border: 1.5px solid var(--accent); border-radius: 8px; padding: 10px 18px; text-align: center; min-width: 230px; }
    .docbox .ruc { font-size: 11.5px; color: var(--soft); letter-spacing: .3px; }
    .docbox .type { display: block; font-size: 14px; font-weight: 700; color: var(--accent); margin: 3px 0; text-transform: uppercase; }
    .docbox .num { font-size: 15px; font-weight: 700; letter-spacing: .5px; }
    .badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; letter-spacing: .2px; }
    .badge.ok { background: #e7f6ec; color: #136c34; } .badge.info { background: #e8effb; color: #1f3b63; }
    .badge.warn { background: #fef3e2; color: #92540a; } .badge.bad { background: #fdecec; color: #a01919; } .badge.mut { background: #eef0f2; color: #555; }
    .banner { border-radius: 8px; padding: 9px 14px; margin: 14px 0; font-weight: 700; text-align: center; font-size: 12px; }
    .banner.draft { background: #fffbeb; color: #92540a; border: 1px dashed #b45309; }
    .banner.warn { background: #fef3e2; color: #92540a; border: 1px dashed #b45309; }
    .banner.bad { background: #fdecec; color: #a01919; border: 1px dashed #b91c1c; }
    table.parties { width: 100%; border-collapse: collapse; margin: 18px 0 4px; }
    table.parties td { width: 50%; vertical-align: top; }
    table.parties td.pl { padding-right: 7px; }
    table.parties td.pr { padding-left: 7px; }
    .party { border: 1px solid var(--line); border-radius: 8px; padding: 12px 14px; }
    .party h4 { margin: 0 0 8px; font-size: 10.5px; text-transform: uppercase; letter-spacing: .6px; color: var(--soft); font-weight: 700; }
    table.kv { border-collapse: collapse; }
    table.kv td { padding: 2px 0; vertical-align: top; }
    table.kv td.k { color: var(--soft); white-space: nowrap; padding-right: 10px; } table.kv td.v { font-weight: 600; }
    table.items { width: 100%; border-collapse: collapse; margin-top: 18px; font-size: 12px; }
    table.items thead th { background: var(--accent); color: #fff; padding: 8px 10px; text-align: left; font-size: 11px; letter-spacing: .3px; }
    table.items tbody td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
    table.items tbody tr:nth-child(even) td { background: #fafbfc; }
    .n { text-align: right; white-space: nowrap; }
    .mono { font-variant-numeric: tabular-nums; }
    .tag { display: inline-block; font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 5px; background: var(--accent-soft); color: var(--accent); }
    table.foot { width: 100%; border-collapse: collapse; margin-top: 18px; }
    table.foot td { vertical-align: top; }
    table.foot td.r { text-align: right; }
    .words .lbl { color: var(--soft); font-size: 10.5px; text-transform: uppercase; letter-spacing: .5px; }
    .words .amt { font-weight: 700; margin-top: 2px; }
    table.totals { width: 320px; border-collapse: collapse; margin-left: auto; }
    table.totals th { text-align: left; color: var(--soft); font-weight: 600; padding: 5px 8px; }
    table.totals td { text-align: right; padding: 5px 8px; white-space: nowrap; }
    table.totals tr.total th, table.totals tr.total td { background: var(--accent-soft); color: var(--accent); font-size: 14px; font-weight: 700; border-radius: 6px; }
    .notes { margin-top: 18px; border-top: 1px solid var(--line); padding-top: 12px; color: var(--soft); font-size: 11px; }
    .notes p { margin: 4px 0; }
    .terms { margin-top: 14px; border: 1px solid var(--line); border-radius: 8px; padding: 12px 14px; font-size: 11.5px; white-space: pre-line; }
    .terms h4 { margin: 0 0 6px; font-size: 10.5px; text-transform: uppercase; letter-spacing: .6px; color: var(--soft); font-weight: 700; }
    @media print {
        body { background: #fff; padding: 0; }
        .sheet { border: 0; border-top: 4px solid var(--accent); border-radius: 0; max-width: none; padding: 0 8px; }
        .party, table.items tbody td { border-color: #ccc; }
    }
</style>
</head>
<body>
<div class="sheet">
    <table class="head">
        <tr>
        <td>
            <div class="issuer-name">{{ $doc['issuer']['legal_name'] ?? $doc['issuer']['brand'] ?? 'NubeConecta' }}</div>
            @if ($doc['issuer']['brand'] && $doc['issuer']['legal_name'])<div class="issuer-meta">Marca: {{ $doc['issuer']['brand'] }}</div>@endif
            <div class="issuer-meta">{{ $doc['issuer']['address'] ?? 'Domicilio no registrado' }}</div>
        </td>
        <td class="r">
            <div class="docbox">
            @if ($doc['issuer']['tax_id'])<div class="ruc">RUC {{ $doc['issuer']['tax_id'] }}</div>@endif
            <span class="type">Cotización</span>
            <div class="num">{{ $doc['number'] ?? 'SIN NUMERAR' }}</div>
            </div>
        </td>
        </tr>
    </table>

    @if ($draft)
        <div class="banner draft">BORRADOR — propuesta en preparación, aún no enviada al cliente.</div>
    @elseif ($doc['status'] === 'expired')
        <div class="banner warn">VENCIDA — esta cotización ya no está vigente.</div>
    @elseif ($doc['status'] === 'rejected')
        <div class="banner bad">RECHAZADA por el cliente.</div>
    @endif

    <table class="parties">
        <tr>
        <td class="pl">
        <div class="party">
            <h4>{{ $doc['client']['is_lead'] ? 'Prospecto' : 'Cliente' }}</h4>
            <table class="kv">
                <tr><td class="k">{{ $doc['client']['is_lead'] ? 'Nombre' : 'Razón social' }}</td><td class="v">{{ $doc['client']['name'] ?? '—' }}</td></tr>
                @if ($doc['client']['trade_name'])<tr><td class="k">{{ $doc['client']['is_lead'] ? 'Empresa' : 'Nombre comercial' }}</td><td class="v">{{ $doc['client']['trade_name'] }}</td></tr>@endif
                @if (! $doc['client']['is_lead'])
                    <tr><td class="k">{{ $docLabel($doc['client']['tax_id_type']) }}</td><td class="v">{{ $doc['client']['tax_id'] ?? '—' }}</td></tr>
                    <tr><td class="k">Dirección</td><td class="v">{{ $doc['client']['address'] ?? '—' }}</td></tr>
                @endif
            </table>
        </div>
        </td>
        <td class="pr">
        <div class="party">
            <h4>Cotización</h4>
            <table class="kv">
                <tr><td class="k">Fecha</td><td class="v">{{ $doc['created_at'] ? \Illuminate\Support\Carbon::parse($doc['created_at'])->format('d/m/Y') : '—' }}</td></tr>
                <tr><td class="k">Válida hasta</td><td class="v">{{ $doc['valid_until'] ? \Illuminate\Support\Carbon::parse($doc['valid_until'])->format('d/m/Y') : 'Sin vencimiento' }}</td></tr>
                <tr><td class="k">Moneda</td><td class="v">{{ $currencyName }}</td></tr>
                @if ($doc['owner'])<tr><td class="k">Asesor</td><td class="v">{{ $doc['owner'] }}</td></tr>@endif
                <tr><td class="k">Estado</td><td class="v"><span class="badge {{ $statusTone }}">{{ $statusLabel }}</span></td></tr>
            </table>
        </div>
        </td>
        </tr>
    </table>

    <table class="items">
        <thead>
        <tr><th class="n">Cant.</th><th>Descripción</th><th>Tipo</th><th class="n">Precio unit.</th><th class="n">Importe</th></tr>
        </thead>
        <tbody>
        @foreach ($doc['items'] as $item)
            <tr>
                <td class="n mono">{{ rtrim(rtrim($item['quantity'], '0'), '.') }}</td>
                <td>{{ $item['description'] }}@if ($item['discount_minor'] > 0)<br><span class="issuer-meta">Descuento: {{ $symbol }} {{ $money($item['discount_minor']) }}</span>@endif</td>
                <td>@if ($item['charge_type'] === 'recurring')<span class="tag">Recurrente {{ $cycleLabel($item['cycle']) }}</span>@else<span class="tag">Pago único</span>@endif</td>
                <td class="n mono">{{ $symbol }} {{ $money($item['unit_price_minor']) }}</td>
                <td class="n mono">{{ $symbol }} {{ $money($item['total_minor']) }}@if ($item['charge_type'] === 'recurring')<span class="issuer-meta">{{ $cycleLabel($item['cycle']) }}</span>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table class="foot">
        <tr>
        <td class="words">
            <div class="lbl">Total estimado, son</div>
            <div class="amt">{{ $words }}</div>
        </td>
        <td class="r">
        <table class="totals">
            @if ($doc['one_time_total_minor'] > 0)
                <tr><th>Pago único</th><td class="mono">{{ $symbol }} {{ $money($doc['one_time_total_minor']) }}</td></tr>
            @endif
            @if ($doc['recurring_total_minor'] > 0)
                <tr><th>Recurrente</th><td class="mono">{{ $symbol }} {{ $money($doc['recurring_total_minor']) }}</td></tr>
            @endif
            <tr><th>IGV</th><td class="mono">{{ $symbol }} {{ $money($doc['tax_minor']) }}</td></tr>
            <tr class="total"><th>Total estimado</th><td class="mono">{{ $symbol }} {{ $money($doc['total_minor']) }}</td></tr>
        </table>
        </td>
        </tr>
    </table>

    @if ($doc['recurring_total_minor'] > 0)
        <div class="notes"><p>Los montos recurrentes se facturan por cada ciclo indicado en cada ítem. El "Total estimado" suma el pago único más un ciclo de los recurrentes.</p></div>
    @endif

    @if ($doc['terms'])
        <div class="terms">
            <h4>Términos y condiciones</h4>
            {{ $doc['terms'] }}
        </div>
    @endif

    <div class="notes">
        <p>Propuesta comercial sin valor tributario. Precios expresados en {{ $currencyName }}, sujetos a los términos indicados.</p>
    </div>
</div>
</body>
</html>
