# Checklist de producción — Inventario Induma (Docker)

Guía detallada: [despliegue-docker.md](despliegue-docker.md).  
Alternativa Ubuntu/Nginx: [despliegue-ubuntu.md](despliegue-ubuntu.md).

## Antes de publicar
- [ ] Backup de base de datos actual.
- [ ] Docker + Compose v2 en el servidor.
- [ ] Puerto `8093` disponible / mapeado.
- [ ] PostgreSQL accesible desde contenedores.
- [ ] Credenciales SMTP para alertas por correo.

## Código
- [ ] Código de `main` en el servidor (`git pull origin main`) — **requiere merge autorizado a main**.
- [ ] `.env` de producción en el servidor (nunca el de desarrollo).

## `.env` mínimo
- [ ] `APP_ENV=production` · `APP_DEBUG=false` · `APP_URL=http://...:8093`
- [ ] `APP_KEY` generado · `APP_TIMEZONE=America/Bogota`
- [ ] `DB_CONNECTION=pgsql` + host/db/user/password alcanzable desde Docker
- [ ] `MAIL_*` SMTP real · `ALERT_EMAIL_ENABLED=true` · destinatarios `@induma.com.co`
- [ ] `FILESYSTEM_DISK=public`

## Arranque Docker
- [ ] `docker compose up -d --build`
- [ ] Contenedores `inventario-app` y `inventario-scheduler` en marcha
- [ ] Migraciones aplicadas (entrypoint del `app` o `migrate --force`)
- [ ] `docker compose exec app php artisan alertas:notificar --dry-run`
- [ ] `docker compose exec app php artisan alertas:notificar` (primera corrida / prueba)

## Post-deploy
- [ ] Login, `/alertas`, dashboard, `/reportes`, import Excel, actas
- [ ] Rol consulta (sin fechas admin, sin bitácora de auditoría)
- [ ] Admin ve heartbeat del scheduler en `/alertas` tras la corrida

## No hacer en producción
- [ ] No `migrate:fresh` / seed de demostración
- [ ] No dejar `APP_DEBUG=true`
- [ ] No subir `.env` al repositorio
- [ ] No omitir el contenedor `scheduler` si se requieren correos diarios
