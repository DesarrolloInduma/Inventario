# Despliegue Docker — Inventario INDUMA

El servidor actual publica la app en Docker (Apache + PHP 8.3) en el puerto **8093**.
Este es el camino de producción. Ubuntu/Nginx queda como alternativa en [despliegue-ubuntu.md](despliegue-ubuntu.md).

## Qué levanta el compose

| Servicio | Contenedor | Función |
|---|---|---|
| `app` | `inventario-app` | Web en `8093→80`. Al arrancar: espera BD, `migrate --force`, `storage:link`, caches de producción |
| `scheduler` | `inventario-scheduler` | `php artisan schedule:work` — dispara `alertas:notificar` a las **07:00 America/Bogota** |

Sin el contenedor `scheduler` las alertas se ven en `/alertas`, pero **no se envían solas** por correo.

## Requisitos en el servidor

- Docker Engine + Docker Compose v2
- Archivo `.env` en la carpeta del proyecto (**no** subir al repo)
- Base de datos accesible desde los contenedores (`DB_HOST` = IP del host, nombre del contenedor Postgres, o `host.docker.internal`)
- SMTP Office 365 (u otro) si se quieren correos de alertas

## `.env` mínimo (producción)

```env
APP_NAME="Inventario INDUMA"
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:...   # php artisan key:generate --show
APP_URL=http://192.168.29.138:8093
APP_TIMEZONE=America/Bogota

DB_CONNECTION=pgsql
DB_HOST=...
DB_PORT=5432
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...

MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=smtp.office365.com
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS="inve_ti@induma.com.co"
MAIL_FROM_NAME="Inventario Ti Induma"

ALERT_EMAIL_ENABLED=true
ALERT_EMAIL_RECIPIENTS=practicante.infra@induma.com.co,inve_TI@induma.com.co
ALERT_SCHEDULE_HOUR=7
ALERT_WARN_DAYS=30
ALERT_CRITICAL_DAYS=15
ALERT_MANT_CICLO_DIAS=180
ALERT_SCHEDULER_STALE_HOURS=25

REPORTES_MAX_ROWS=3000
FILESYSTEM_DISK=public

HARDWARE_BULK_DELETE_PASSWORD='...'
```

La contraseña SMTP y la del borrado masivo van **solo** en `.env` del servidor.
`HARDWARE_BULK_DELETE_PASSWORD` habilita el borrado permanente de varios equipos desde el listado; si queda vacía, esa opción no aparece.

## Pasos para TI (subir / actualizar)

```bash
# 1) Backup de la BD antes de actualizar
# 2) Código (main o el tag/release indicado)
git fetch origin
git checkout main
git pull origin main

# 3) .env de producción ya presente en el servidor
# 4) Build y arranque (app + scheduler de alertas)
docker compose up -d --build

# 5) Verificar
docker compose ps
docker compose logs -f app --tail=100
docker compose logs -f scheduler --tail=50

# 6) Prueba de alertas (dentro del contenedor app)
docker compose exec app php artisan alertas:notificar --dry-run
docker compose exec app php artisan alertas:notificar
docker compose exec app php artisan schedule:list
```

Tras el primer `alertas:notificar` exitoso, un admin en `/alertas` debe ver la última ejecución del programador.

## Actualización posterior

```bash
git pull origin main
docker compose up -d --build
docker compose exec app php artisan migrate --force
docker compose exec app php artisan alertas:notificar --dry-run
```

El entrypoint del servicio `app` ya ejecuta `migrate --force` al arrancar (`RUN_MIGRATIONS=true`).

## Red y base de datos

- Si Postgres corre en otro compose (p. ej. `inventario-postgres`), use la misma red Docker o `DB_HOST` alcanzable.
- `extra_hosts: host.docker.internal` permite apuntar a un servicio en el host del servidor.
- El volumen `storage-data` conserva actas, fotos y logs entre reinicios.

## PHP en la imagen

La imagen incluye `memory_limit=512M`, `max_execution_time=120` y zona `America/Bogota` (`docker/php-custom.ini`), necesarios para reportes PDF e importaciones.

## Comprobación rápida post-deploy

- [ ] `http://SERVIDOR:8093/login` responde
- [ ] Login admin y consulta
- [ ] `/alertas` lista alertas
- [ ] `docker compose ps` muestra `inventario-app` y `inventario-scheduler` healthy/running
- [ ] `alertas:notificar --dry-run` muestra destinatarios y `mail_enabled=true` (si SMTP está bien)
- [ ] Correo de prueba recibido (o historial en `/alertas/historial`)
- [ ] `/reportes` genera un PDF
- [ ] Consulta no ve fechas restringidas ni bitácora de auditoría

## No hacer

- No `migrate:fresh` ni seed de demostración en producción
- No `APP_DEBUG=true`
- No commitear `.env`
- No publicar solo el servicio `app` si se esperan alertas por correo automáticas
