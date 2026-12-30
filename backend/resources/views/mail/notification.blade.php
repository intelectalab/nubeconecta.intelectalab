@php
    /** Envoltura HTML de marca para los avisos por correo. Estilos en línea por
        compatibilidad con clientes de correo. Los colores vienen del tema de la
        marca (brands.theme); si falta, usa una paleta neutra. */
    $primary    = $primary    ?? '#1f2937';
    $onPrimary  = $onPrimary  ?? '#ffffff';
    $accent     = $accent     ?? '#2563eb';
    $muted      = $muted      ?? '#646973';
    $brandName  = $brandName  ?? config('app.name');
    $year       = $year       ?? date('Y');
@endphp
<!DOCTYPE html>
<html lang="es" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>{{ $brandName }}</title>
</head>
<body style="margin:0; padding:0; background:#f4f5f7; -webkit-text-size-adjust:100%; -ms-text-size-adjust:100%;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f5f7;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px; max-width:100%; background:#ffffff; border:1px solid #e5e7eb; border-radius:12px; overflow:hidden; font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
                    <tr>
                        <td style="background:{{ $primary }}; padding:22px 32px;">
                            <span style="color:{{ $onPrimary }}; font-size:20px; font-weight:700; letter-spacing:.2px;">{{ $brandName }}</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="height:4px; line-height:4px; font-size:0; background:{{ $accent }};">&nbsp;</td>
                    </tr>
                    <tr>
                        <td style="padding:28px 32px; color:#111827; font-size:15px; line-height:1.6;">
                            {!! $body !!}
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:18px 32px; border-top:1px solid #eef0f3; color:{{ $muted }}; font-size:12px; line-height:1.5;">
                            {{ $brandName }} · Este es un mensaje automático; por favor, no respondas a este correo.
                            @if(!empty($supportEmail))
                                <br>¿Tienes dudas? Escríbenos a <a href="mailto:{{ $supportEmail }}" style="color:{{ $accent }}; text-decoration:none;">{{ $supportEmail }}</a>.
                            @endif
                        </td>
                    </tr>
                </table>
                <div style="color:#9aa0aa; font-size:11px; margin-top:14px; font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">© {{ $year }} {{ $brandName }}</div>
            </td>
        </tr>
    </table>
</body>
</html>
