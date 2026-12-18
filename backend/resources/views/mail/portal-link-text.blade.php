@php($place = ($audience ?? 'portal') === 'panel' ? 'panel administrativo' : 'portal de clientes')
Hola {{ $recipientName }},

@if ($kind === 'invitation')
Te dieron acceso al {{ $place }} de {{ $brand }}. Crea tu contraseña para activar tu cuenta:
@else
Recibimos una solicitud para restablecer la contraseña de tu cuenta del {{ $place }} de {{ $brand }}. Crea una nueva aquí:
@endif

{{ $url }}

El enlace es de un solo uso y vence en {{ $expiresIn }}.
@if ($kind === 'invitation')
Si no esperabas esta invitación, ignora este correo.
@else
Si no lo solicitaste, ignora este correo: tu contraseña actual sigue igual.
@endif
Nunca te pediremos tu contraseña por correo.

{{ $brand }}
