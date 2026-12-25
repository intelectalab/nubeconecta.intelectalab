<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Acceso compartido</title>
<style nonce="{{ $nonce }}">
  * { box-sizing: border-box; }
  body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 20px; background: #f4f6fb; color: #0f1b2e; font: 16px/1.5 system-ui, "Segoe UI", Arial, sans-serif; }
  main { width: 100%; max-width: 520px; background: #fff; border: 1px solid #d6e1ed; border-radius: 12px; padding: 28px; }
  h1 { font-size: 20px; margin: 0 0 8px; }
  p { margin: 0 0 16px; color: #43516b; }
  button { min-height: 44px; padding: 0 20px; border: 0; border-radius: 8px; background: #0056b2; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
  button:disabled { opacity: .6; cursor: default; }
  button:focus-visible { outline: 3px solid #8ab8ea; outline-offset: 2px; }
  pre { margin: 0 0 16px; padding: 14px; background: #f4f6fb; border: 1px solid #d6e1ed; border-radius: 8px; white-space: pre-wrap; overflow-wrap: anywhere; font: 15px/1.5 ui-monospace, Consolas, monospace; }
  [hidden] { display: none; }
</style>
</head>
<body>
<main>
  <h1>Le compartieron un acceso</h1>
  <div id="ask">
    <p>Este enlace se puede abrir un número limitado de veces. Ábralo cuando esté listo para guardar el dato en un lugar seguro.</p>
    <button type="button" id="open">Ver el acceso</button>
  </div>
  <div id="result" hidden>
    <p>Guárdelo ahora: es posible que no pueda volver a verlo.</p>
    <pre id="value"></pre>
    <button type="button" id="copy">Copiar</button>
  </div>
  <p id="message" role="alert" hidden></p>
  <noscript><p>Active JavaScript para ver el acceso.</p></noscript>
</main>
<script nonce="{{ $nonce }}">
  (function () {
    var byId = function (id) { return document.getElementById(id); };
    var open = byId('open');
    var say = function (text) { byId('message').textContent = text; byId('message').hidden = false; };
    open.addEventListener('click', function () {
      open.disabled = true;
      byId('message').hidden = true;
      fetch(location.href, { method: 'POST', headers: { Accept: 'application/json' }, credentials: 'omit', cache: 'no-store' })
        .then(function (r) { return r.json().then(function (body) { return { status: r.status, body: body }; }); })
        .then(function (r) {
          if (r.status === 200) {
            byId('value').textContent = r.body.data.value;
            byId('ask').hidden = true;
            byId('result').hidden = false;
          } else if (r.status === 404) {
            byId('ask').hidden = true;
            say('Este enlace ya se usó, venció o fue anulado. Pida uno nuevo a quien se lo envió.');
          } else { throw new Error(); }
        })
        .catch(function () { open.disabled = false; say('No se pudo abrir el acceso. Inténtelo otra vez.'); });
    });
    byId('copy').addEventListener('click', function () {
      navigator.clipboard.writeText(byId('value').textContent).then(function () { byId('copy').textContent = 'Copiado'; }, function () { say('No se pudo copiar. Selecciónelo a mano.'); });
    });
  })();
</script>
</body>
</html>
