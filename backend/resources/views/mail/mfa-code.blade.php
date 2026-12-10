<!doctype html>
<html lang="es">
<body style="margin:0;padding:24px;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#1f2933">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">
    <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#fff;border-radius:8px;padding:32px">
      <tr><td style="font-size:20px;font-weight:bold;color:#5f9a32;padding-bottom:16px">{{ $brand }}</td></tr>
      <tr><td style="font-size:15px;line-height:1.6">
        <p>Hola {{ $recipientName }},</p>
        <p>Usa este código para verificar tu identidad y continuar con el acceso a {{ $brand }}:</p>
        <p style="margin:24px 0;text-align:center">
          <span style="display:inline-block;background:#f0f4f8;border:1px solid #d9e2ec;border-radius:8px;padding:16px 28px;font-size:30px;font-weight:bold;letter-spacing:8px;color:#1f2933">{{ $code }}</span>
        </p>
        <p>El código vence en {{ $minutes }} {{ $minutes === 1 ? 'minuto' : 'minutos' }} y solo puede usarse una vez.</p>
        <p style="color:#52606d;font-size:13px">Si no intentabas iniciar sesión, ignora este correo y cambia tu contraseña por precaución. Nunca te pediremos este código por teléfono ni por chat.</p>
      </td></tr>
    </table>
  </td></tr></table>
</body>
</html>
