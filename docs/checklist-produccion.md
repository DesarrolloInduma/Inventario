# Checklist de producción — Inventario Induma (Ubuntu)

Guía detallada: [despliegue-ubuntu.md](despliegue-ubuntu.md).

## Antes de publicar
- [ ] Backup de base de datos actual (si ya hay datos).
- [ ] Servidor Ubuntu con Nginx + PHP-FPM ≥ 8.2 y extensiones Laravel (`pgsql`, `mbstring`, `xml`, `curl`, `zip`, `gd`, `bcmath`, `intl`).
- [ ] PostgreSQL 16 listo (no SQLite) con usuario y base creados.
- [ ] Dominio / sitio y HTTPS (Certbot).
- [ ] Credenciales SMTP si se quieren alertas por correo.

## Código
- [ ] Código de `main` en el servidor (`git pull origin main`).
- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] `npm ci && npm run build` (o subir `public/build` ya compilado)
- [ ] `.env` de producción (nunca el de desarrollo / T_TI6).

## `.env` mínimo
- [ ] `APP_ENV=production` · `APP_DEBUG=false` · `APP_URL=https://...`
- [ ] `APP_KEY` generado (`php artisan key:generate`)
- [ ] `DB_CONNECTION=pgsql` + host/db/user/password
- [ ] `MAIL_*` real si hay alertas por correo
- [ ] `ALERT_WARN_DAYS` / `ALERT_CRITICAL_DAYS` / `ALERT_SCHEDULE_HOUR` (opc.)
- [ ] `FILESYSTEM_DISK=public` (actas/fotos)

## Nginx y permisos
- [ ] Site basado en `deploy/nginx-inventario.conf.example` (root → `public/`)
- [ ] `sudo nginx -t` y reload
- [ ] `storage/` y `bootstrap/cache/` escribibles por `www-data`

## Post-deploy
- [ ] `php artisan migrate --force`
- [ ] `php artisan storage:link`
- [ ] `php artisan config:cache` · `route:cache` · `view:cache`
- [ ] Cron: `sudo bash scripts/register-alertas-cron.sh`
- [ ] Crear admins reales (`practicante.infra@induma.com.co`, `inve_TI@induma.com.co`); no usar `admin123`
- [ ] Probar login, import Excel, actas, PDF mantenimientos, `/alertas`, dashboard
- [ ] Probar rol consulta (sin fechas admin en detalle)

## No hacer en producción
- [ ] No `migrate:fresh` / seed de demostración
- [ ] No dejar `APP_DEBUG=true`
- [ ] No subir `.env` al repositorio
- [ ] No depender del Programador de tareas de Windows / IIS
