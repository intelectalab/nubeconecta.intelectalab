<!doctype html>
<html lang="es">
<body style="margin:0;padding:24px;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#1f2933">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">
    <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#fff;border-radius:8px;padding:32px">
      <tr><td style="font-size:20px;font-weight:bold;color:#0056b2;padding-bottom:16px">{{ $brand }}</td></tr>
      <tr><td style="font-size:15px;line-height:1.6">
        <p>Hola {{ $recipientName }},</p>
        <p>Tu cuenta de administrador en el panel de {{ $brand }} ya está lista. Para entrar, crea tu contraseña con el siguiente botón.</p>
        <p style="margin:24px 0"><a href="{{ $url }}" style="background:#0056b2;color:#fff;text-decoration:none;padding:12px 22px;border-radius:6px;display:inline-block;font-weight:bold">Crear mi contraseña</a></p>
        <p>El enlace es de un solo uso y vence en {{ $expiresIn }}. Si el botón no funciona, copia esta dirección en tu navegador:<br><span style="word-break:break-all;color:#52606d">{{ $url }}</span></p>
        <p style="color:#52606d;font-size:13px">Después de crear tu contraseña entrarás a tu panel para administrar tu negocio. Si no esperabas este correo, ignóralo: no se creará ninguna contraseña. Nunca te pediremos tu contraseña por correo.</p>
      </td></tr>
    </table>
  </td></tr></table>
</body>
</html>
