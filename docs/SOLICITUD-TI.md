# Solicitud TI — Centro de reportes PDF

## Revisar en PHP (producción y staging)

Los PDF se generan **al vuelo** con DomPDF. Listados grandes consumen memoria y tiempo de CPU.

| Parámetro | Recomendado mínimo | Notas |
|---|---|---|
| `memory_limit` | `256M` (preferible `512M`) | DomPDF carga HTML + tipografías en memoria |
| `max_execution_time` | `120` | Generación con miles de filas |
| `REPORTES_MAX_ROWS` (`.env`) | `3000` (ajustar según hardware) | Límite de filas de detalle; el PDF avisa si trunca |

## Operación

```bash
php artisan migrate --force   # solo si hay migraciones pendientes del release
# No se guardan PDF en disco público.
```

## Seguridad

- Consulta: sin fechas restringidas de inventario, sin claves de licencia, sin documentos, sin diagnósticos reservados, sin movimientos/bajas ni bitácora de auditoría HTML.
- Cada generación queda en bitácora (`Auditoria`) con reporte + filtros, sin contenido sensible.

## Contacto app

Equipo Inventario INDUMA — rama `develop` / release correspondiente.
