# Solicitud TI — Inventario INDUMA (Docker + alertas + reportes)

## Qué subir

Desplegar con **Docker Compose** según [despliegue-docker.md](despliegue-docker.md):

```bash
git pull origin main   # tras autorización de merge a main
docker compose up -d --build
```

Deben quedar **dos** contenedores:

1. `inventario-app` — aplicación web (puerto 8093)
2. `inventario-scheduler` — alertas diarias (`schedule:work`)

## Alertas por correo

En el `.env` del servidor:

- `MAIL_MAILER=smtp` (no `log` / `array`)
- `ALERT_EMAIL_ENABLED=true`
- `ALERT_EMAIL_RECIPIENTS=...@induma.com.co`
- `APP_TIMEZONE=America/Bogota`

Prueba:

```bash
docker compose exec app php artisan alertas:notificar --dry-run
docker compose exec app php artisan alertas:notificar
```

## PHP / reportes PDF

La imagen Docker ya fija:

| Parámetro | Valor en imagen |
|---|---|
| `memory_limit` | `512M` |
| `max_execution_time` | `120` |
| `REPORTES_MAX_ROWS` | `3000` (ajustable en `.env`) |

## Seguridad

- Consulta: sin fechas restringidas, sin claves de licencia, sin documentos, sin diagnósticos reservados, sin movimientos/bajas ni bitácora de auditoría HTML.
- No subir `.env` ni secretos al repositorio.
- Backup de BD antes de migrar.

## Contacto

Equipo Inventario INDUMA.
