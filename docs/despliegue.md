# Poner el hub en producción

Guía para hacerlo una vez, sin saber administrar servidores. **Hetzner** alquila
el servidor, **Ploi** lo instala y lo mantiene desde un panel web, y tú solo
rellenas formularios y pegas unos pocos comandos.

Pasos comprobados en la documentación oficial el 24-12-2026 (enlaces al final).
Los nombres de los menús de Ploi pueden variar un poco; donde su documentación
no da el nombre exacto, la guía lo dice.

Reserva una mañana. Escribe aquí tus datos antes de empezar:

| Dato | Ejemplo | El tuyo |
| --- | --- | --- |
| Dominio del hub | `hub.tuempresa.com` | |
| IP del servidor (paso 2) | `203.0.113.10` | |

En los comandos, cambia siempre `hub.tuempresa.com` y `203.0.113.10` por los tuyos.

## Qué vas a contratar

| Servicio | Para qué | Precio al mes, sin IVA |
| --- | --- | --- |
| Hetzner Cloud CX23 (2 vCPU, 4 GB, 40 GB) | Servidor en Alemania o Finlandia | 5,99 € |
| Copias de disco de Hetzner | Recuperar el servidor entero | desde 1,10 € |
| Hetzner Object Storage | Guardar las copias de la base de datos | 6,49 € |
| Ploi Pro | Panel, despliegues y copias programadas | 13 € |
| **Total aproximado** | | **27 €** |

Hace falta **Ploi Pro**: el plan Basic (8 €) no incluye las copias de seguridad.
Hay 5 días de prueba de Pro sin tarjeta. Los mensajes de WhatsApp los cobra Meta aparte.

Si Hetzner marca el CX23 como no disponible, prueba la otra ubicación o el CX33
(8,99 €). Evita los CAX: usan otro tipo de procesador y aquí no se han probado.

## Paso 1. Cuentas y contratos

1. Crea una cuenta en [Hetzner](https://console.hetzner.com) y otra en
   [Ploi](https://ploi.io). **Activa la verificación en dos pasos en las dos**:
   quien entre en ellas puede leer datos de salud.
2. En Hetzner, acepta el contrato de encargado del tratamiento (DPA) en
   <https://accounts.hetzner.com/account/dpa>. Indica como datos: contacto,
   contenido de mensajes y datos de salud; como afectados: pacientes y clientes.
3. Ploi también tiene acceso al servidor. Su web dice que cumple el RGPD, pero no
   hemos encontrado un DPA publicado: **pídeselo a su soporte antes de meter
   datos de pacientes**.
4. Consulta con quien te lleve la protección de datos si necesitas una evaluación
   de impacto. Esta guía no sustituye ese consejo.

## Paso 2. Servidor

1. En Hetzner Console, crea un **proyecto** llamado `hub`.
2. Dentro del proyecto: **Security → API Tokens** → genera un token con permiso de
   lectura y escritura. Cópialo: solo se ve una vez.
3. En Ploi, en tu perfil, añade **Hetzner** como proveedor de servidores y pega el token.
4. En Ploi, crea un servidor con estos valores:

   | Campo | Valor |
   | --- | --- |
   | Proveedor | Hetzner |
   | Tipo | Server (servidor web completo) |
   | Región | Núremberg o Helsinki |
   | Plan | CX23 |
   | Sistema | **Ubuntu 24.04 LTS** (Ploi propone 26.04: cámbialo) |
   | Servidor web | NGINX |
   | PHP | **8.3** |
   | Base de datos | **MySQL 8.4** |

5. Espera a que termine la instalación y apunta la IP. Ploi enseña o envía las
   contraseñas del servidor y de la base de datos: guárdalas en tu gestor de contraseñas.
6. En Hetzner Console, abre **Backups → Enable Backups** y elige el servidor. Hace una
   copia diaria del disco y guarda las 7 últimas.

Redis y el cortafuegos vienen instalados. Ploi abre solo los puertos 22, 80 y 443;
no abras el 6379 (Redis) ni el 3306 (MySQL).

## Paso 3. Dominio (DNS)

Donde gestiones el dominio (la empresa a la que se lo compraste), añade:

| Tipo | Nombre | Valor |
| --- | --- | --- |
| A | `hub` | la IP del servidor |

No añadas un registro AAAA: si apunta mal, el certificado falla. Si usas
Cloudflare, deja la nube en gris hasta tener el certificado.

Para comprobarlo, desde tu ordenador: `ping hub.tuempresa.com` debe mostrar la IP
del servidor. Puede tardar desde minutos hasta unas horas.

## Paso 4. Web, repositorio y base de datos

En Ploi, dentro del servidor:

1. **Base de datos**: crea una llamada `hub` con un usuario `hub`. Guarda la contraseña.
2. **Sitio nuevo**: dominio `hub.tuempresa.com`, tipo de proyecto **Laravel**,
   directorio web `/public`.
3. **Repositorio**: conecta tu GitHub y elige `LuismaCascales/hub-mensajeria`, rama
   `main`. Si te ofrece instalar dependencias de Composer o ejecutar migraciones,
   **desmárcalo**: lo hace nuestro script.
4. **Zero downtime deployment**: déjalo desactivado. Cambia las carpetas y el
   script y las rutas de esta guía no están preparados para ello.

## Paso 5. Variables de entorno

### La clave APP_KEY

Es la llave que descifra mensajes, nombres y tokens. **Si se pierde, esos datos no
se recuperan, ni siquiera con copia de seguridad.**

1. Entra en el servidor desde la terminal de tu ordenador. Antes, añade tu clave
   pública en la sección de claves SSH del servidor en Ploi.

   ```sh
   ssh ploi@203.0.113.10
   ```

2. Genera la clave. Si el editor de entorno de Ploi ya trae una `APP_KEY` con valor,
   usa esa y sáltate este comando:

   ```sh
   echo "base64:$(openssl rand -base64 32)"
   ```

3. Guárdala **ahora**, antes de seguir, como se explica en [Custodia de APP_KEY](#custodia-de-app_key).

### El archivo .env

En el sitio, abre el editor de entorno (`.env`), sustituye todo por este bloque y
rellena lo que está entre `< >`:

```dotenv
APP_NAME="Hub Mensajería"
APP_ENV=production
APP_KEY=<APP_KEY>
APP_DEBUG=false
APP_URL=https://hub.tuempresa.com

APP_LOCALE=es
APP_FALLBACK_LOCALE=en
BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning
LOG_DAILY_DAYS=14

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=hub
DB_USERNAME=hub
DB_PASSWORD='<CONTRASEÑA_BD>'

QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis
SESSION_SECURE_COOKIE=true
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379

FILESYSTEM_DISK=local
BROADCAST_CONNECTION=log
MAIL_MAILER=log

META_APP_ID=<ID_APP_META>
META_APP_SECRET=<CLAVE_SECRETA_META>
META_WEBHOOK_VERIFY_TOKEN=<TEXTO_VERIFICACION>
META_GRAPH_VERSION=v24.0

HEALTH_CHECK_QUEUE=true
WEBHOOK_EVENTS_RETENTION_DAYS=30
```

- `<APP_KEY>` incluye el `base64:` del principio. Deja las comillas simples de la contraseña.
- El id y la clave de Meta están en developers.facebook.com → tu app →
  Configuración → Básica. Para el texto de verificación sirve `openssl rand -hex 32`.
- `WEBHOOK_EVENTS_RETENTION_DAYS=30` borra a los 30 días la copia técnica de lo que
  envía Meta. Los mensajes de la bandeja **no** se borran. Con `0` no se borra nada.
- Cuando se incorpore el bot, añade `ANTHROPIC_API_KEY` (de platform.claude.com) para que
  responda con IA. Sin ella solo usa menús y palabras clave.
- `META_GRAPH_VERSION`: Meta retira la v24.0 el 18-02-2028.
- **Si cambias el `.env` más adelante, vuelve a desplegar**: hasta entonces no se aplica.

## Paso 6. Primer despliegue

En el sitio, sustituye el **Deploy script** de Ploi por este:

```sh
cd {SITE_DIRECTORY}
git pull origin main
PHP={SITE_PHP} bash deploy/deploy.sh
sudo service {SITE_PHP}-fpm reload
```

Ploi rellena lo que va entre llaves. Si el script que trae por defecto recarga PHP
con una línea distinta, conserva la suya en lugar de la última.

Pulsa **Deploy**. Al final debe decir `Despliegue terminado.`

El script [`deploy/deploy.sh`](../deploy/deploy.sh) pone el hub en mantenimiento,
instala dependencias, actualiza la base de datos, aplica el `.env`, avisa a los
workers y lo vuelve a abrir. Durante esos segundos responde 503 y Meta reintenta más tarde.

Deja desactivado el despliegue automático con cada cambio en GitHub hasta que todo
funcione; así decides tú cuándo se publica.

## Paso 7. HTTPS

En el sitio: **SSL → Let's Encrypt → Save**. Se renueva solo. Si falla, casi siempre
es el DNS del paso 3. Meta exige un certificado válido, así que no sigas sin él.

Abre `https://hub.tuempresa.com/up`. De momento **debe dar error 500**: faltan la
cola y las tareas del paso 8.

## Paso 8. Cola y tareas programadas

**Cola** (procesa los mensajes que llegan). En el sitio → **Queue**, añade:

| Campo | Valor |
| --- | --- |
| Connection | `redis` |
| Queue | `default` |
| Processes | `3` |
| Timeout | `60` |
| Sleep | `1` |
| Tries | `3` |

El Timeout debe ser siempre menor que 90; si no, un mensaje podría procesarse dos veces.

**Tareas programadas.** En el servidor → **Cron jobs**, añade uno (si Ploi ya creó uno
con `schedule:run` para este sitio, no lo dupliques):

| Campo | Valor |
| --- | --- |
| Command | `php8.3 /home/ploi/hub.tuempresa.com/artisan schedule:run` |
| User | `ploi` |
| Frequency | cada minuto |

Con ese único cron funcionan:

| Cuándo | Tarea |
| --- | --- |
| Cada minuto | Señal de vida de la cola, que consulta `/up` |
| 04:10 | Borra avisos fallidos de hace más de 14 días |
| 04:20 | Borra copias de webhooks procesadas y caducadas |

**Comprobación.** Espera dos minutos y ejecuta en el servidor:

```sh
cd /home/ploi/hub.tuempresa.com
php8.3 artisan hub:comprobar
```

Todo debe salir con ✓ y `/up` debe responder bien. Lo que salga con ✗ dice qué corregir.

## Paso 9. Copias de seguridad

Haz este paso **antes** de conectar ningún número real.

1. Hetzner Console → **Object Storage → Create Bucket**: ubicación distinta de la del
   servidor, visibilidad **Private**. Nombre único, por ejemplo `hub-copias-tuempresa`.
2. **Security → S3 Credentials → Generate credentials**. Guarda las dos claves; la
   secreta solo se ve una vez.
3. En Ploi, perfil → **Backup configurations** → tipo **Custom S3**:

   | Campo | Valor |
   | --- | --- |
   | Endpoint | `https://fsn1.your-objectstorage.com` (o `nbg1`, `hel1`, según la ubicación) |
   | Region | `fsn1` (o la que corresponda) |
   | Bucket, claves | los de los puntos 1 y 2 |

4. En Ploi → **Backups → Databases**, crea la copia de `hub`: cada noche a las 03:00,
   conservar 30, formato ZIP y **con contraseña**. La contraseña no puede llevar `&`, `@` ni
   `$`, y no se puede cambiar después. Guárdala en tu gestor.
5. Activa las notificaciones de Ploi: tras 5 fallos seguidos deja de hacer copias.
6. Lanza una copia ahora y haz el [ensayo de restauración](#ensayo-de-restauración).

La contraseña del ZIP importa: el texto de los mensajes y los nombres van cifrados en
la base de datos, pero **los teléfonos y los nombres de las clínicas no**.

### Custodia de APP_KEY

La copia de la base de datos **no** contiene APP_KEY. Es a propósito: quien robe una
copia no puede leer los mensajes. Pero tienes que guardar la clave tú.

- Guárdala en **dos sitios**: tu gestor de contraseñas y un papel o memoria USB en
  lugar seguro. Apunta la fecha y «Hub – APP_KEY producción».
- **Nunca** en el bucket de las copias, en el repositorio, en un correo ni en un chat.
- Que otra persona de confianza sepa dónde está.
- No la regeneres nunca. `php artisan key:generate` en producción deja ilegibles los datos.
- Las copias de disco de Hetzner sí llevan clave y datos juntos. Protege esa cuenta.

**Si crees que alguien la ha visto**, cámbiala sin perder datos: en `.env`, mueve la
actual a `APP_PREVIOUS_KEYS=`, pon una nueva en `APP_KEY=`, despliega y ejecuta
`hub:comprobar`. **Guarda las dos para siempre**: lo antiguo sigue cifrado con la anterior.
Eso no protege las copias ya robadas. Avisa a quien te lleve la protección de datos: puede
haber obligación de notificarlo en 72 horas.

### Ensayo de restauración

Hazlo el primer día y cada tres meses. No toca los datos reales.

1. En Ploi, crea una base de datos vacía `hub_ensayo` con un usuario `hub_ensayo`.
2. Descarga la última copia del bucket, descomprímela con su contraseña y súbela desde
   tu ordenador:

   ```sh
   scp copia.sql ploi@203.0.113.10:/home/ploi/ensayo.sql
   ```

3. En el servidor, impórtala (pide la contraseña de `hub_ensayo`):

   ```sh
   mysql -u hub_ensayo -p hub_ensayo < /home/ploi/ensayo.sql
   ```

4. Comprueba que APP_KEY la descifra:

   ```sh
   cd /home/ploi/hub.tuempresa.com
   read -rsp "Contraseña de hub_ensayo: " CLAVE; echo
   APP_CONFIG_CACHE=/tmp/sin-cache.php DB_DATABASE=hub_ensayo DB_USERNAME=hub_ensayo \
     DB_PASSWORD="$CLAVE" php8.3 artisan hub:comprobar
   ```

   En «Datos cifrados» todo debe salir con ✓. Si sale ✗, esa APP_KEY no es la de la copia.
5. Borra `/home/ploi/ensayo.sql`, el archivo de tu ordenador y la base `hub_ensayo`.

### Restaurar de verdad

**Se ha estropeado la base de datos, pero el servidor funciona**

1. Pon el hub en mantenimiento: `php8.3 artisan down`.
2. Haz una copia del estado actual, aunque esté mal.
3. En Ploi, abre las copias de la base de datos → **Files** → **Restore**. Si no funciona con
   el ZIP con contraseña (su documentación no lo aclara), impórtala a mano como en el
   ensayo, sobre `hub`.
4. Ejecuta `php8.3 artisan migrate --force`, `php8.3 artisan up` y `php8.3 artisan hub:comprobar`.

**Se ha perdido el servidor**

1. Repite los pasos 2 a 8 con un servidor nuevo, poniendo **la misma APP_KEY** que tenías
   guardada (y `APP_PREVIOUS_KEYS`, si la usabas).
2. Importa la última copia y termina como en el caso anterior.
3. Cambia la IP en el DNS y pide otra vez el certificado.

Con una copia cada noche puedes perder hasta un día de mensajes. Meta reintenta hasta 7 días lo
que no pudo entregar, pero no reenvía lo que ya entregó.

## Paso 10. Webhook de Meta

Necesitas la app, el número y el token permanente de [meta-setup.md](meta-setup.md).

1. En la app de Meta → **WhatsApp → Configuración** (en las apps nuevas: **Casos de uso →
   Personalizar → Configuración**):
   - URL de devolución de llamada: `https://hub.tuempresa.com/api/webhooks/meta`
   - Token de verificación: el valor de `META_WEBHOOK_VERIFY_TOKEN`
2. Guarda. Si no lo acepta, revisa que el token coincide y que desplegaste tras editar el `.env`.
3. Suscríbete al campo **messages**.
4. Pasa la app a modo **Live / Publicada**: en desarrollo Meta no envía algunos avisos.
5. Suscribe la app a tu cuenta de WhatsApp (WABA). Sin esto puede que no llegue nada.
   En el servidor:

   ```sh
   read -rsp "Token permanente de Meta: " TOKEN; echo
   curl -X POST "https://graph.facebook.com/v24.0/<WABA_ID>/subscribed_apps" \
     -H "Authorization: Bearer $TOKEN"
   unset TOKEN
   ```

   Debe responder `{"success":true}`.

## Paso 11. Primera prueba real

Usa un número tuyo y tu propio móvil, no los de una clínica. En el servidor, dentro de
`/home/ploi/hub.tuempresa.com`:

1. Da de alta el CRM. Muestra el token y el secreto **una sola vez**; guárdalos:

   ```sh
   php8.3 artisan hub:crm-crear "FisioCRM"
   ```

   Si el CRM ya sabe recibir avisos, añade `--webhook-url=https://...`.
2. Crea una cuenta de prueba:

   ```sh
   read -rsp "HUB_API_TOKEN: " HUB; echo
   curl -X PUT https://hub.tuempresa.com/api/v1/accounts/prueba \
     -H "Authorization: Bearer $HUB" -H "Accept: application/json" \
     -H "Content-Type: application/json" -d '{"name":"Cuenta de prueba"}'
   ```

3. Conecta el número. Pide el token de Meta sin mostrarlo:

   ```sh
   php8.3 artisan hub:whatsapp-conectar fisiocrm prueba <PHONE_NUMBER_ID> --waba=<WABA_ID>
   ```

4. Desde tu móvil, escribe «Hola» a ese número.
5. Comprueba que ha llegado:

   ```sh
   curl https://hub.tuempresa.com/api/v1/accounts/prueba/conversations \
     -H "Authorization: Bearer $HUB" -H "Accept: application/json"
   ```

6. Responde (tienes 24 horas desde tu «Hola»). Pon tu móvil con el 34 delante y sin `+`:

   ```sh
   curl -X POST https://hub.tuempresa.com/api/v1/accounts/prueba/messages \
     -H "Authorization: Bearer $HUB" -H "Accept: application/json" \
     -H "Content-Type: application/json" -d '{"to":"34600111222","text":"Funciona"}'
   unset HUB
   ```

7. Ejecuta `php8.3 artisan hub:comprobar`. Si te llega «Funciona» y todo sale con ✓, está en marcha.

## Vigilancia

`https://hub.tuempresa.com/up` da 200 si todo va bien y 500 si falla la base de datos,
Redis o la cola (5 minutos sin avanzar).

Conecta esa dirección a un servicio externo que te avise al móvil o por correo; hay varios
gratuitos. Ploi también lo hace, pero solo en su plan Unlimited (30 €).

## Si algo falla

| Síntoma | Qué mirar |
| --- | --- |
| `/up` da 500 | `php8.3 artisan hub:comprobar` dice cuál es la causa |
| «Sin conexión con la caché» | Falta Redis para PHP. Como root: `apt install -y php8.3-redis && systemctl restart php8.3-fpm` |
| «La cola no avanza» | En Ploi, que el worker (Queue) y el cron estén activos |
| El despliegue falla y la web da 503 | Sigue en mantenimiento a propósito. Corrige y despliega otra vez |
| Meta no verifica el webhook | Token distinto, falta HTTPS o no desplegaste tras editar el `.env` |
| Meta verifica, pero no llegan mensajes | Campo `messages`, app publicada y `subscribed_apps` (paso 10) |
| Llegan al hub, pero no al CRM | `php8.3 artisan queue:failed`; con el CRM arreglado, `php8.3 artisan queue:retry all` |

Los errores quedan en `storage/logs/`.

## Mantenimiento

- **Cada mes**: actualiza los paquetes del servidor desde Ploi y reinícialo si lo pide.
- **Cada tres meses**: ensayo de restauración.
- **Al cambiar el código**: si una versión nueva usa otra cola además de `default`, hay que
  añadirla al worker del paso 8.

## Fuentes oficiales

- Ploi: [precios](https://ploi.io/pricing),
  [Hetzner como proveedor](https://ploi.io/documentation/server-providers/add-hetzner-as-server-provider),
  [tipos de servidor](https://ploi.io/documentation/server/available-server-types),
  [opciones al crear servidor](https://developers.ploi.io/servers/create-server),
  [cola](https://ploi.io/documentation/laravel/how-do-i-set-up-a-queue-worker),
  [cron](https://ploi.io/documentation/server/how-do-i-create-a-cron-job),
  [SSL](https://ploi.io/documentation/ssl/how-do-i-request-a-letsencrypt-certificate),
  [copias](https://ploi.io/documentation/database/how-do-i-set-up-database-and-file-backups),
  [restaurar](https://ploi.io/documentation/database/how-do-i-restore-a-database-backup),
  [cortafuegos](https://ploi.io/documentation/server/how-do-i-manage-firewall-rules)
- Hetzner: [planes](https://www.hetzner.com/cloud/cost-optimized/),
  [copias del servidor](https://docs.hetzner.com/cloud/servers/getting-started/enabling-backups/),
  [Object Storage](https://www.hetzner.com/storage/object-storage/),
  [claves S3](https://docs.hetzner.com/storage/object-storage/getting-started/generating-s3-keys/),
  [DPA](https://docs.hetzner.com/general/company-and-policy/data-protection-at-hetzner/)
- Meta: [configurar el webhook](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/create-webhook-endpoint),
  [requisitos](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/overview/),
  [subscribed_apps](https://developers.facebook.com/documentation/business-messaging/whatsapp/solution-providers/manage-webhooks/),
  [versiones](https://developers.facebook.com/docs/graph-api/changelog/versions/)

Las variables `{SITE_DIRECTORY}` y `{SITE_PHP}` del paso 6 no aparecen en la documentación de
Ploi que hemos podido leer, sino en scripts publicados por usuarios. Compáralas con el
script que Ploi trae por defecto antes de sustituirlo.
