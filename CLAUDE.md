# Hub Mensajería

Plataforma central de WhatsApp (y más adelante Instagram) que da servicio a
varios CRMs propios (FisioCRM, CRM Reformas...). Cada CRM tiene muchas
**cuentas** (p. ej. las clínicas de FisioCRM) y cada cuenta conecta su propio
número de WhatsApp. Laravel 13, PHP 8.3.

## Conceptos

- `CrmApp`: un CRM. Se autentica con `Authorization: Bearer <token>` (en BD
  solo el hash) y recibe avisos firmados en `webhook_url`.
- `Account`: cliente final de un CRM (clínica). Clave: `(crm_app_id, external_id)`.
  Un CRM nunca puede ver ni tocar cuentas de otro: toda consulta de la API
  pasa por `ApiController::account()`.
- `Channel`: número de WhatsApp (`provider_id` = phone_number_id) o cuenta de
  Instagram de una cuenta. Token de Meta cifrado.
- `Contact`, `Conversation`, `Message`: bandeja. `Message.body/payload` y
  `Contact.name` van cifrados (datos de salud, RGPD): no quitar esos casts.
- `BotSettings`: bot de la cuenta (menú, palabras clave, horario, información).
  `AiUsage`: tokens por llamada a la IA, sin contenido.
- `WebhookEvent`: copia cruda de cada webhook de Meta.

## Flujos

- Entrada: Meta → `POST /api/webhooks/meta` (firma `X-Hub-Signature-256` con
  `META_APP_SECRET`) → se guarda `WebhookEvent` y se responde 200 → job
  `ProcessMetaWebhook` reparte por `phone_number_id` → job
  `DeliverCrmWebhook` avisa al CRM (`message.received`, `message.status`).
- Salida: CRM → `POST /api/v1/accounts/{id}/messages` → `MessageSender`.
  Texto libre solo dentro de 24 h desde el último mensaje del cliente; fuera,
  solo plantillas aprobadas (`outside_customer_window`).
- Bot: `ProcessMetaWebhook` → job `RunBot` (espera unos segundos para juntar
  mensajes seguidos) → `BotEngine`: urgencias y petición de persona, menú,
  palabras clave y, si nada encaja, `AiResponder` (Claude, `config/bot.php`).
  Ante duda o error, `Handoff` pone `mode = human` y avisa al CRM
  (`conversation.handoff`). El bot nunca da consejo médico. Si contesta una
  persona, calla hasta `bot_resumes_at`.
- La API pública está documentada en `docs/api.md`: mantenerla al día con
  cada cambio de endpoints o eventos.

## Fases

1. (hecho) Núcleo: cuentas, canales, webhook de Meta, API, avisos al CRM.
2. (hecho) Bot: menús, palabras clave e IA (Claude) por cuenta, con paso a humano (`Conversation.mode`).
3. Recordatorios programados (citas de FisioCRM) con botones confirmar/cancelar.
4. Instagram: publicaciones programadas.
5. Alta automática de clínicas con Embedded Signup (Tech Provider de Meta).
   Hoy el alta es manual: `php artisan hub:crm-crear` y `hub:whatsapp-conectar`.

## Convenciones

- Código en inglés; textos para personas, comentarios y docs en castellano.
- Tests: `php artisan test` (SQLite en memoria, sin red: `Http::fake` y
  `Http::preventStrayRequests()`). Todo cambio con tests.
- Estilo: `./vendor/bin/pint`.
- La IA se prueba con respuestas simuladas (`MockHandler` de Guzzle), nunca con la API real.
- Nunca guardar tokens ni secretos en el repo ni mostrarlos en logs.
- Despliegue: pendiente de elegir servidor (con root, en la UE, workers de
  cola permanentes). Aún no hay producción.
