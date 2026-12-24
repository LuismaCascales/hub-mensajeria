#!/usr/bin/env bash
# Despliegue en producción. Lo llama el "Deploy script" de Ploi después de
# "git pull" (ver docs/despliegue.md). También se puede lanzar a mano:
#   PHP=php8.3 bash deploy/deploy.sh
set -Eeuo pipefail
cd "$(dirname "$0")/.."

PHP="${PHP:-php}"
COMPOSER="${COMPOSER:-$PHP $(command -v composer)}"

if [ ! -f .env ] || ! grep -q '^APP_KEY=.' .env; then
    echo "ERROR: falta .env o APP_KEY. No la genera este script: con una clave nueva los datos ya cifrados serían ilegibles." >&2
    exit 1
fi

on_error() {
    echo >&2
    echo "ERROR: el despliegue ha fallado. Si el hub estaba en mantenimiento, sigue en mantenimiento:" >&2
    echo "Meta y los CRMs reintentan, no se pierden mensajes entrantes. Corrige el error y vuelve a desplegar." >&2
}
trap on_error ERR

# En mantenimiento se responde 503 y los workers no cogen trabajos nuevos.
# En el primer despliegue todavía no hay vendor/ y no hay nada que parar.
# Si un despliegue anterior quedó a medias, "down" puede fallar: se sigue igual.
if [ -f vendor/autoload.php ]; then
    $PHP artisan down --retry=15 || echo "Aviso: no se pudo activar el mantenimiento; se continúa."
fi

$COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress
$PHP artisan config:clear
$PHP artisan migrate --force
$PHP artisan optimize
$PHP artisan queue:restart
$PHP artisan up

echo "Despliegue terminado."
