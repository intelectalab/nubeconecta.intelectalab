# Contrato entre NubeConecta y el SaaS de facturación propio

Lo que el SaaS de facturación debe ofrecer para que NubeConecta emita con él. El lado de NubeConecta ya está construido (`OwnEInvoiceConnector`). La definición para herramientas está en `api/facturador-propio.openapi.yaml`.

## 1. Reparto

| NubeConecta | SaaS de facturación |
| --- | --- |
| Decide qué se factura y asigna serie y número | Genera el XML, lo firma y lo envía a SUNAT |
| Conserva una copia del XML, el CDR y el estado | Guarda el certificado digital y las claves SOL |
| Muestra el estado a finanzas y al cliente | Informa el estado y entrega XML, CDR y PDF |

NubeConecta nunca pide ni guarda el certificado ni la clave SOL del SaaS.

## 2. Conexión

- Dirección base con HTTPS, por ejemplo `https://facturador.example.com`. Sin redirecciones.
- `Authorization: Bearer <clave>`. Una clave corresponde a **un solo RUC**.
- `Idempotency-Key` en cada `POST`. La misma clave devuelve la misma respuesta y no emite otra vez.
- Tiempo máximo de respuesta: 30 segundos. Si SUNAT demora más, responda `pending`.

En NubeConecta: **Infraestructura → Proveedores**, ficha del proveedor, parte «Conexión», elija «SaaS de facturación propio», llene RUC, dirección, clave de API y clave secreta del webhook, guarde y pulse **Probar conexión**.

## 3. Operaciones

| Método y ruta | Para qué |
| --- | --- |
| `GET /v1/ping` | Probar. Devuelve `version` e `issuer_tax_id` (el RUC de la clave) |
| `POST /v1/documents` | Emitir |
| `GET /v1/documents/{id}` | Consultar. `404` si no existe |
| `POST /v1/documents/{id}/void` | Pedir la baja, con `reason` |
| `GET /v1/documents/{id}/void` | Consultar la baja. `404` si no se pidió |

`{id}` es `{RUC}-{tipo}-{serie}-{número}`, por ejemplo `20000000001-01-F001-25`. Tipos: `01` factura, `03` boleta, `07` nota de crédito, `08` nota de débito.

## 4. Emitir

```json
{
  "id": "20000000001-01-F001-25",
  "type": "01", "series": "F001", "number": 25,
  "issue_date": "2026-12-23", "due_date": "2026-12-30",
  "currency": "PEN", "operation": "domestic",
  "issuer": { "tax_id": "20000000001", "legal_name": "EMPRESA DE PRUEBA S.A.C.", "address": "Lima" },
  "customer": { "tax_id_type": "ruc", "tax_id": "20000000002", "legal_name": "CLIENTE DE PRUEBA S.A.C.", "address": "Lima" },
  "items": [{ "description": "Hosting anual", "unit": "ZZ", "quantity": "1", "unit_value": "100.00", "subtotal": "100.00", "tax": "18.00", "total": "118.00", "tax_affectation": "10" }],
  "totals": { "taxable": "100.00", "unaffected": "0.00", "tax": "18.00", "total": "118.00" },
  "tax_rate_percent": "18.00",
  "modifies": null
}
```

- Los importes son **texto con punto decimal**, no números. Así no se pierden céntimos.
- `tax_id_type`: `ruc`, `dni`, `ce`, `passport`, `foreign_tax_id` u `other`.
- `operation`: `domestic` o `export`. `tax_affectation`: `10` gravado, `30` inafecto, `40` exportación.
- En una nota, `modifies` trae `type`, `full_number`, `issue_date`, `reason_code` y `reason`.
- El SaaS valida que los totales cuadren. No los recalcula ni los cambia: si no cuadran, responde 422.

## 5. Respuesta

Igual para emitir, consultar y dar de baja:

```json
{
  "status": "accepted",
  "reference": "doc_01H...",
  "code": "0",
  "message": "La Factura F001-25 ha sido aceptada",
  "hash": "resumen del XML",
  "files": {
    "xml": "https://facturador.example.com/f/abc.xml",
    "cdr": "https://facturador.example.com/f/abc-cdr.zip",
    "pdf": "https://facturador.example.com/f/abc.pdf"
  }
}
```

| `status` | Significa | Qué hace NubeConecta |
| --- | --- | --- |
| `accepted` | SUNAT lo aceptó | Guarda XML y CDR |
| `pending` | Aún sin respuesta | Vuelve a consultar cada 10 minutos |
| `rejected` | SUNAT lo rechazó | Avisa a finanzas |

En una baja, `accepted` significa que SUNAT aceptó la baja.

**Códigos HTTP:** `200` o `201` con el estado. `422` si los datos están mal (con `code` y `message`): se trata como rechazo. `401` o `403` si la clave no vale. `404` solo al consultar. `429` y `5xx` son fallas temporales: NubeConecta consulta antes de reenviar.

Regla clave: **si un documento ya fue recibido, `POST /v1/documents` con el mismo `id` devuelve su estado y no lo emite otra vez.** Si llega el mismo `id` con otros datos, responda `409` con `code = document_conflict`.

Los enlaces de `files` deben abrir con HTTPS y durar al menos 24 horas; NubeConecta descarga su copia.

## 6. Avisos (webhook)

Cuando cambie un estado, el SaaS llama a la dirección que muestra NubeConecta en la conexión del proveedor:

`POST https://<panel>/api/v1/webhooks/einvoice?account=<id>`

```json
{ "event_id": "evt_123", "event": "document.updated", "document_id": "20000000001-01-F001-25" }
```

Cabecera: `X-Einvoice-Signature: t=<segundos Unix>,v1=<firma>`. La firma es HMAC-SHA256 en hexadecimal minúscula de `<t>.<cuerpo exacto>` con la clave secreta del webhook.

```php
$t = time();
$firma = hash_hmac('sha256', $t.'.'.$cuerpo, $secreto);
// X-Einvoice-Signature: t={$t},v1={$firma}
```

- Se rechaza con `401` si la firma no coincide o tiene más de 5 minutos.
- `event_id` es único. Un aviso repetido se responde `200` y se ignora.
- El aviso no trae el estado: NubeConecta lo consulta con `GET`. Si el aviso falla, se entera en la consulta de cada 10 minutos.
- Si no recibe `200`, reintente con espera creciente y el mismo `event_id`.

## 7. Lista para dar por lista la integración

1. `GET /v1/ping` devuelve el RUC de la clave.
2. Factura en soles y en dólares; boleta con DNI; exportación sin IGV.
3. Nota de crédito y de débito sobre una factura aceptada.
4. Rechazo de SUNAT con su código y mensaje.
5. Mismo envío dos veces: un solo comprobante.
6. Corte de red después de recibir: al consultar aparece.
7. Baja aceptada, pendiente y rechazada.
8. Aviso con firma buena, mala, vencida y repetida.
9. Clave de otro RUC: no emite.

Todo esto se prueba primero en el entorno de pruebas de SUNAT, con datos ficticios.

## 8. Antes de emitir de verdad

- El contador confirma qué autorización de SUNAT necesita el SaaS si va a emitir para otras empresas.
- El contador confirma los plazos de `billing.einvoice.invoice_deadline_days`, `receipt_deadline_days` y `void_deadline_days`.
- Deje **una sola conexión activa por RUC**. Si cambia de Nubefact al SaaS propio, use una serie nueva y espere a que no quede ningún comprobante pendiente en el anterior.
