# Alertas por correo — SMTP, Mailtrap y scheduler

## Destinatarios

- Variable: `ALERT_EMAIL_RECIPIENTS` (lista separada por coma).
- Default: `practicante.infra@induma.com.co`
- Solo se aceptan correos `@induma.com.co` (`IndumaEmail`).

## Variables MAIL_*

```
MAIL_MAILER=smtp
MAIL_HOST=sandbox.smtp.mailtrap.io
MAIL_PORT=2525
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS="noreply@induma.com.co"
MAIL_FROM_NAME="${APP_NAME}"

ALERT_EMAIL_RECIPIENTS=practicante.infra@induma.com.co
ALERT_SCHEDULE_HOUR=7
ALERT_EMAIL_MAX_RETRIES=3
# ALERT_EMAIL_ENABLED=true
```

Con `MAIL_MAILER=log` o `array` el envío queda deshabilitado (alertas in-app siguen). Force: `ALERT_EMAIL_ENABLED=true`.

### Mailtrap

1. Crear inbox en Mailtrap.
2. Copiar host/port/user/pass SMTP a `MAIL_*`.
3. `php artisan config:clear`
4. `php artisan alertas:notificar --dry-run`
5. `php artisan alertas:notificar` (o `--force` para ignorar dedupe).

### SMTP corporativo

Use host/puerto/credenciales Induma. No commitear secretos.

## Comando

```
php artisan alertas:notificar
php artisan alertas:notificar --force
php artisan alertas:notificar --dry-run
```

Historial admin: `/alertas/historial` (solo lectura).

## Scheduler diario (America/Bogota)

En `bootstrap/app.php` → `alertas:notificar` a la hora `ALERT_SCHEDULE_HOUR` (default 07:00).

Cada corrida **exitosa** del comando (no `--dry-run`, no fallo total de correo) actualiza `alerta_scheduler_estado`. En `/alertas` el admin ve aviso si pasan más de `ALERT_SCHEDULER_STALE_HOURS` (default 25).

### Docker (producción del servidor actual)

```bash
docker compose up -d --build
docker compose exec app php artisan alertas:notificar --dry-run
docker compose ps   # debe aparecer inventario-scheduler
```

Guía: [despliegue-docker.md](despliegue-docker.md).

### Ubuntu (alternativa)

```bash
sudo bash scripts/register-alertas-cron.sh /var/www/inventario www-data
```

Detalle: [despliegue-ubuntu.md](despliegue-ubuntu.md). En Windows local (solo desarrollo): `scripts/register-alertas-scheduler.ps1`.

## Dedupe

Clave única: `tipo + serial + umbral(15|30) + destinatario`. Reintentos fallidos hasta `ALERT_EMAIL_MAX_RETRIES`.
