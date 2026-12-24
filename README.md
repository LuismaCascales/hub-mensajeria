# Hub Mensajería

Hub central de WhatsApp (e Instagram) para varios CRMs. Ver `CLAUDE.md` para
la arquitectura, `docs/api.md` para integrar un CRM y `docs/meta-setup.md`
para configurar Meta. Para ponerlo en producción, `docs/despliegue.md`.

## Desarrollo local

```sh
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
php artisan test
```

## Alta manual (fase A)

```sh
php artisan hub:crm-crear "FisioCRM" --webhook-url=https://fisiocrm.example/hub/webhook
# el CRM da de alta la clínica: PUT /api/v1/accounts/{id}
php artisan hub:whatsapp-conectar fisiocrm {id-clinica} {phone_number_id} --telefono="+34 ..."
```
