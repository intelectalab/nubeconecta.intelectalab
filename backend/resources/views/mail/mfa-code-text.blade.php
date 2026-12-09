Hola {{ $recipientName }},

Usa este código para verificar tu identidad y continuar con el acceso a {{ $brand }}:

{{ $code }}

El código vence en {{ $minutes }} {{ $minutes === 1 ? 'minuto' : 'minutos' }} y solo puede usarse una vez.

Si no intentabas iniciar sesión, ignora este correo y cambia tu contraseña por precaución.
Nunca te pediremos este código por teléfono ni por chat.

{{ $brand }}
