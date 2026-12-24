# API del hub para los CRMs (v1)

Base: `https://<dominio-del-hub>/api/v1`. Todas las peticiones llevan
`Authorization: Bearer <HUB_API_TOKEN>` y `Accept: application/json`.
`{account}` es el id de la cuenta (clínica) **en tu CRM** (`external_id`).

## Cuentas

### `PUT /accounts/{account}`
Crea o actualiza la cuenta. Llamarlo al dar de alta o editar una clínica.
```json
{ "name": "Clínica Pérez", "timezone": "Europe/Madrid", "is_active": true }
```
Respuesta `201` (creada) o `200`, con `data.channels` (canales conectados, sin tokens).

### `GET /accounts/{account}`

## Bot

Cada cuenta tiene su bot, apagado hasta que el CRM lo activa. Orden al
contestar: urgencias, reclamaciones y peticiones de hablar con una persona →
audios, fotos y documentos (pasan a una persona) → menú → palabras clave → IA.
Sin IA (desactivada, sin `clinic_info` o sin clave en el hub) ofrece el menú y,
si no basta, pasa a una persona.

### `GET /accounts/{account}/bot`
### `PUT /accounts/{account}/bot`
Cambia solo los campos enviados (`menu`, `keywords` y `hours` se sustituyen enteros).
```json
{
  "is_enabled": true,
  "ai_enabled": true,
  "active_when": "always",
  "hours": {
    "mon": [{ "open": "09:00", "close": "14:00" }, { "open": "16:00", "close": "20:00" }],
    "sat": []
  },
  "menu": {
    "text": "¡Hola! ¿En qué te ayudamos?",
    "button": "Ver opciones",
    "options": [
      { "id": "precios", "title": "Precios", "description": "Tarifas y bonos", "action": "reply", "reply": "La sesión cuesta 45 €." },
      { "id": "persona", "title": "Hablar con alguien", "action": "handoff" }
    ]
  },
  "keywords": [
    { "words": ["dirección", "dónde estáis"], "action": "reply", "reply": "Calle Mayor, 1" },
    { "words": ["información"], "action": "menu" }
  ],
  "clinic_info": "Servicios, precios, cómo pedir cita, aparcamiento...",
  "tone": "Cercano, de tú, frases cortas",
  "handoff_message": null,
  "resume_after_hours": 12
}
```
- `active_when`: `always`, `open` (solo con la clínica abierta) o `closed` (solo
  cerrada). Los dos últimos necesitan `hours`, en la zona horaria de la cuenta;
  un día sin tramos es un día cerrado.
- `menu`: hasta 10 opciones, `title` de 24 caracteres y `description` de 72. Sale
  al saludar. Hasta 3 opciones sin descripción y con títulos de 20 caracteres
  van como botones; si no, como lista. `action`: `reply` o `handoff`.
- `keywords`: `action` `reply`, `menu` o `handoff`. Palabra o frase entera, sin
  distinguir tildes ni mayúsculas. Gana la primera de la lista que coincida.
- `clinic_info`: lo único que sabe la IA de la clínica (máx. 20.000 caracteres).
  No incluir datos de pacientes.
- `handoff_message`: texto al pasar a una persona; `null` usa el del hub. En una
  urgencia siempre se envía el del hub, que remite al 112 y al 024.
- `resume_after_hours`: horas que calla el bot desde la última intervención de
  una persona (1 a 720); `null` = no vuelve solo.
- La respuesta añade `ai_available`: si el hub tiene clave de IA.

La IA no da consejo médico, no ve la agenda y no gestiona citas.

### `GET /accounts/{account}/ai-usage?from=2026-12-01&to=2026-12-31`
Consumo de IA en tokens: `data.total` y `data.days` (por día UTC y modelo), con
`requests`, `input_tokens`, `output_tokens`, `cache_read_tokens` y
`cache_write_tokens`. Sin fechas, los últimos 30 días.

## Conversaciones

- `GET /accounts/{account}/conversations?unread=1&per_page=30` — ordenadas por último mensaje.
  Cada una incluye `contact`, `unread_count`, `mode`, `bot_resumes_at`,
  `customer_window_open` y `customer_window_expires_at`.
- `GET /accounts/{account}/conversations/{id}` 
- `GET /accounts/{account}/conversations/{id}/messages?per_page=50` — del más reciente al más antiguo.
- `POST /accounts/{account}/conversations/{id}/read` — pone `unread_count` a 0.
- `PUT /accounts/{account}/conversations/{id}/mode` — quién contesta:
  `{ "mode": "human", "resume_after_hours": 4 }` calla al bot y `{ "mode": "bot" }`
  se la devuelve. `resume_after_hours` es opcional (por defecto, el de la cuenta);
  `null` = hasta que el CRM vuelva a poner `bot`. Devuelve la conversación.

`mode` es `bot` en las conversaciones nuevas, aunque el bot solo contesta si la
cuenta lo tiene activado. `human` significa que la lleva una persona.

## Enviar mensajes

### `POST /accounts/{account}/messages`
`to`: teléfono internacional, solo dígitos, sin `+` (`34600111222`).

Texto libre (solo si el cliente escribió en las últimas 24 h):
```json
{ "to": "34600111222", "text": "Te esperamos mañana a las 10:00" }
```
Texto con botones (hasta 3; texto de 1024 caracteres y títulos de 20):
```json
{ "to": "34600111222", "text": "¿Te viene bien?", "buttons": [{ "id": "si", "title": "Sí" }, { "id": "no", "title": "No" }] }
```
Texto con lista (hasta 10 opciones en total; títulos de 24, descripción de 72):
```json
{
  "to": "34600111222",
  "text": "¿Qué día prefieres?",
  "list": { "button": "Ver días", "sections": [
    { "title": "Esta semana", "rows": [{ "id": "lun", "title": "Lunes", "description": "Por la mañana" }] }
  ]}
}
```
Los botones y listas también necesitan la ventana de 24 h. Los ids que empiezan
por `bot:` están reservados. Lo que pulse el cliente llega en `message.reply`.

**Un texto enviado por aquí calla al bot** en esa conversación, porque se
entiende que ha contestado una persona. Si lo envía el CRM solo, añade
`"automated": true`. Las plantillas nunca lo callan.

Plantilla aprobada en Meta (siempre permitida; es lo que se usa para recordatorios):
```json
{
  "to": "34600111222",
  "contact_name": "Ana López",
  "template": {
    "name": "recordatorio_cita",
    "language": "es",
    "components": [
      { "type": "body", "parameters": [
        { "type": "text", "text": "Ana" },
        { "type": "text", "text": "martes 16 a las 10:00" }
      ]}
    ]
  },
  "reference": "cita-55"
}
```
`reference` es un id libre de tu CRM; vuelve en los avisos de estado.

Respuestas: `201` con el mensaje (`status: "sent"`); `422` con `code`
`outside_customer_window` (usar plantilla) o `no_channel` (la cuenta no tiene
WhatsApp); `502` `provider_error` con el error de Meta en `error`.

## Avisos del hub a tu CRM (webhooks)

`POST` a la `webhook_url` del CRM con JSON:
```json
{
  "id": "uuid del aviso (úsalo para ignorar repetidos)",
  "event": "message.received",
  "account_external_id": "clinica-1",
  "created_at": "2026-12-14T10:00:00+00:00",
  "data": { }
}
```
Cabeceras: `X-Hub-Event`, `X-Hub-Delivery` (= id) y `X-Hub-Signature`.
**Verifica siempre la firma** sobre el cuerpo crudo:
```php
$expected = 'sha256='.hash_hmac('sha256', $request->getContent(), env('HUB_WEBHOOK_SECRET'));
abort_unless(hash_equals($expected, (string) $request->header('X-Hub-Signature')), 403);
```
Responde 2xx rápido. Si no, el hub reintenta (10 s, 1 min, 5 min, 15 min, 1 h).

Eventos:
- `message.received`: `data.conversation_id`, `data.contact {id, name}`, `data.message`.
  Si el cliente ha pulsado un botón u opción, `data.message.reply {id, title}`.
  El bot solo contesta a sus propios botones; los del CRM los gestiona el CRM.
- `conversation.handoff`: el bot pasa la conversación a una persona.
  `data.conversation_id`, `data.contact {id, name}`, `data.message_id` (el mensaje
  del cliente), `data.bot_resumes_at` y `data.reason`:
  `customer_request` (lo ha pedido), `ai_unsure` (el bot no sabe),
  `sensitive_topic` (salud, quejas...), `emergency` (posible urgencia: avisar
  cuanto antes), `unsupported_message` (audio, foto, documento...) o `error`.
- `message.status`: `data.message_id`, `data.reference`, `data.status`
  (`sent` → `delivered` → `read`, o `failed` con `data.error`).
