# Configurar Meta para el hub

## Fase A: números propios (ahora)

1. **Cartera de negocio** (business.facebook.com): verifica la empresa
   (Configuración → Centro de seguridad → Verificación del negocio).
2. **App** (developers.facebook.com → Mis apps → Crear app → tipo *Business*),
   vinculada a esa cartera. Añade el producto **WhatsApp**.
3. **Número**: en WhatsApp Manager → Números de teléfono → Añadir. Número que
   no tenga WhatsApp activo (o borra antes esa cuenta). Elige el nombre visible.
4. **Token permanente**: Configuración del negocio → Usuarios del sistema →
   crear uno (Admin) → asignarle la app y la cuenta de WhatsApp → Generar
   token con permisos `whatsapp_business_messaging` y
   `whatsapp_business_management`. Este token se pega en
   `php artisan hub:whatsapp-conectar` (nunca en el chat ni en el repo).
5. **Webhook**: en la app → WhatsApp → Configuración:
   - URL: `https://<dominio-del-hub>/api/webhooks/meta`
   - Token de verificación: el valor de `META_WEBHOOK_VERIFY_TOKEN`
   - Suscribirse al campo `messages`.
6. `.env` del hub: `META_APP_ID`, `META_APP_SECRET` (App → Configuración →
   Básica) y `META_WEBHOOK_VERIFY_TOKEN`.
7. **Plantillas** (WhatsApp Manager → Plantillas): crear p. ej.
   `recordatorio_cita` (categoría *Utilidad*, idioma español) con botones de
   respuesta rápida "Confirmo" / "Cancelar".
8. **Pago**: añadir método de pago a la cuenta de WhatsApp Business.

## Fase B: clínicas clientes (en paralelo)

1. Con la empresa verificada, solicitar ser **Tech Provider** desde la app.
2. **App Review**: pedir acceso avanzado a `whatsapp_business_messaging` y
   `whatsapp_business_management` (y los de Instagram en la fase 4), con
   vídeos del hub funcionando (se graban cuando la fase A esté en marcha).
3. Configurar **Embedded Signup** (Facebook Login for Business). El hub
   tendrá una pantalla "Conectar WhatsApp" para que cada clínica conecte su
   número; cada clínica paga sus mensajes a Meta.
