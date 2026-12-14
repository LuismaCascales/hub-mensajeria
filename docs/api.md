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

## Conversaciones

- `GET /accounts/{account}/conversations?unread=1&per_page=30` — ordenadas por último mensaje.
  Cada una incluye `contact`, `unread_count`, `customer_window_open` y
  `customer_window_expires_at`.
- `GET /accounts/{account}/conversations/{id}` 
- `GET /accounts/{account}/conversations/{id}/messages?per_page=50` — del más reciente al más antiguo.
- `POST /accounts/{account}/conversations/{id}/read` — pone `unread_count` a 0.

## Enviar mensajes

### `POST /accounts/{account}/messages`
`to`: teléfono internacional, solo dígitos, sin `+` (`34600111222`).

Texto libre (solo si el cliente escribió en las últimas 24 h):
```json
{ "to": "34600111222", "text": "Te esperamos mañana a las 10:00" }
```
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
- `message.status`: `data.message_id`, `data.reference`, `data.status`
  (`sent` → `delivered` → `read`, o `failed` con `data.error`).
