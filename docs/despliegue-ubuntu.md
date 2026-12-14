# Despliegue en Ubuntu Server — Inventario INDUMA

Producción objetivo: **Ubuntu + Nginx + PHP-FPM 8.2+ + PostgreSQL 16 + cron**.

Guía rápida. Checklist: [checklist-produccion.md](checklist-produccion.md). Ejemplo Nginx: [`deploy/nginx-inventario.conf.example`](../deploy/nginx-inventario.conf.example).

## 1. Requisitos en el servidor

```bash
sudo apt update
sudo apt install -y nginx postgresql postgresql-contrib \
  php8.3-fpm php8.3-cli php8.3-pgsql php8.3-mbstring php8.3-xml \
  php8.3-curl php8.3-zip php8.3-gd php8.3-bcmath php8.3-intl \
  unzip git curl
```

Instale Composer y Node.js 20+ si va a compilar assets en el servidor. Alternativa: subir `public/build` ya generado desde CI o su PC.

Cree la base y el usuario PostgreSQL (ajuste nombres y clave):

```bash
sudo -u postgres psql -c "CREATE USER inventario WITH PASSWORD 'CAMBIAR';"
sudo -u postgres psql -c "CREATE DATABASE inventario OWNER inventario;"
```

## 2. Código desde `main`

```bash
sudo mkdir -p /var/www/inventario
sudo chown "$USER":www-data /var/www/inventario
cd /var/www/inventario
git clone https://github.com/DesarrolloInduma/Inventario.git .
# o, si ya existe el clon:
git fetch origin && git checkout main && git pull origin main
```

## 3. Dependencias y assets

```bash
cd /var/www/inventario
composer install --no-dev --optimize-autoloader
# Si compila en el servidor:
npm ci && npm run build
```

## 4. `.env` de producción

```bash
cp .env.example .env
php artisan key:generate
```

Valores mínimos:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://su-dominio.indumapps.com

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=inventario
DB_USERNAME=inventario
DB_PASSWORD=CAMBIAR

FILESYSTEM_DISK=public

# SMTP real si hay alertas por correo
MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS="inve_ti@induma.com.co"
MAIL_FROM_NAME="Inventario Ti Induma"
ALERT_EMAIL_ENABLED=true
ALERT_EMAIL_RECIPIENTS=practicante.infra@induma.com.co,inve_TI@induma.com.co
ALERT_SCHEDULE_HOUR=7
```

No copie el `.env` de desarrollo. No suba `.env` al repositorio.

## 5. Permisos

```bash
cd /var/www/inventario
sudo chown -R www-data:www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 775 {} \;
sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;
```

El resto del código puede quedar con el usuario de despliegue; PHP-FPM debe poder escribir en `storage` y `bootstrap/cache`.

## 6. Migraciones y enlace de storage

**Solo** migrate forzado. Nunca `migrate:fresh` ni el seeder de demostración.

```bash
cd /var/www/inventario
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

## 7. Nginx

```bash
sudo cp deploy/nginx-inventario.conf.example /etc/nginx/sites-available/inventario
sudo nano /etc/nginx/sites-available/inventario   # dominio, root y socket PHP-FPM
sudo ln -sf /etc/nginx/sites-available/inventario /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

HTTPS: Certbot (`sudo apt install certbot python3-certbot-nginx` y `sudo certbot --nginx -d su-dominio`).

## 8. Cron del scheduler (alertas)

```bash
cd /var/www/inventario
sudo bash scripts/register-alertas-cron.sh
# o con ruta explícita:
sudo bash scripts/register-alertas-cron.sh /var/www/inventario www-data
```

Compruebe:

```bash
sudo crontab -u www-data -l
sudo -u www-data php /var/www/inventario/artisan schedule:list
```

## 9. Administradores reales

No use `admin@inventario.local` / `admin123`. Cree los admins en el servidor (cambie `TU_CLAVE`):

```bash
cd /var/www/inventario
sudo -u www-data php artisan tinker --execute="
App\Models\User::updateOrCreate(
  ['email' => 'practicante.infra@induma.com.co'],
  ['name' => 'Practicante Infra', 'password' => 'TU_CLAVE', 'role' => 'admin', 'activo' => true]
);
App\Models\User::updateOrCreate(
  ['email' => 'inve_TI@induma.com.co'],
  ['name' => 'Inventario TI', 'password' => 'TU_CLAVE', 'role' => 'admin', 'activo' => true]
);
"
```

## 10. Verificación

- Login con los admins reales.
- Dashboard, `/alertas`, importación Excel, actas, PDF de mantenimientos.
- Rol `consulta` sin fechas de entrega/ingreso.
- Tras el primer `schedule:run` diario exitoso, `/alertas` muestra la última ejecución (o aviso si pasan >25 h).

## Actualizaciones posteriores

```bash
cd /var/www/inventario
git pull origin main
composer install --no-dev --optimize-autoloader
# npm ci && npm run build   # si cambió el frontend
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
sudo systemctl reload php8.3-fpm   # o la versión instalada
```
