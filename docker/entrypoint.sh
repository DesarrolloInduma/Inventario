#!/bin/sh
set -eu

cd /var/www/html

mkdir -p \
  storage/framework/cache \
  storage/framework/sessions \
  storage/framework/views \
  storage/logs \
  storage/app/public \
  bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
chmod -R ug+rwx storage bootstrap/cache 2>/dev/null || true

if [ -z "${APP_KEY:-}" ]; then
  echo "ERROR: APP_KEY no está definido en el entorno/.env del contenedor." >&2
  exit 1
fi

echo "Inventario: esperando base de datos..."
i=0
until php artisan migrate:status >/tmp/migrate-status.out 2>&1; do
  i=$((i + 1))
  if [ "$i" -ge 60 ]; then
    echo "ERROR: la base de datos no respondió a tiempo." >&2
    cat /tmp/migrate-status.out >&2 || true
    exit 1
  fi
  sleep 2
done

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  echo "Inventario: ejecutando migraciones..."
  php artisan migrate --force
fi

if [ ! -L public/storage ]; then
  php artisan storage:link || true
fi

if [ "${APP_ENV:-local}" = "production" ]; then
  php artisan config:cache
  php artisan route:cache
  php artisan view:cache
fi

echo "Inventario: listo ($(printf '%s' "$*"))."
exec "$@"
