# Checklist de producción — Inventario Induma

## Antes de publicar
- [ ] Backup de base de datos actual (si ya hay datos).
- [ ] Confirmar servidor: IIS (Windows) o Nginx/Apache (Linux) + PHP ≥ 8.2.
- [ ] PostgreSQL listo (no SQLite) con usuario y DB creados.
- [ ] Dominio / sitio (ej. inventarioweb.indumapps.com) y HTTPS.
- [ ] Credenciales SMTP si se quieren alertas por correo.

## Código
- [ ] Código de `main` en el servidor (`git pull` o ZIP).
- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] `npm ci && npm run build` (o subir `public/build` ya compilado)
- [ ] Copiar `.env` de producción (nunca el de T_TI6).

## `.env` mínimo
- [ ] `APP_ENV=production` · `APP_DEBUG=false` · `APP_URL=https://...`
- [ ] `APP_KEY` generado (`php artisan key:generate`)
- [ ] `DB_CONNECTION=pgsql` + host/db/user/password
- [ ] `MAIL_*` real si hay alertas por correo
- [ ] `ALERT_WARN_DAYS` / `ALERT_CRITICAL_DAYS` (opc.)
- [ ] `FILESYSTEM_DISK=public` (actas/fotos)

## Post-deploy
- [ ] `php artisan migrate --force`
- [ ] `php artisan storage:link`
- [ ] `php artisan config:cache` · `route:cache` · `view:cache`
- [ ] Permisos de escritura en `storage/` y `bootstrap/cache/`
- [ ] Crear admin real (no usar `admin123` del seed demo)
- [ ] Probar login, import Excel, actas, PDF mantenimientos, `/alertas`, dashboard
- [ ] Probar rol consulta (sin fechas admin en detalle)

## No hacer en producción
- [ ] No `migrate:fresh` / seed demo
- [ ] No dejar `APP_DEBUG=true`
- [ ] No subir `.env` al repositorio
