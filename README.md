# Inventario INDUMA

Aplicación web para el inventario de activos tecnológicos de INDUMA: computadores, impresoras, cámaras, software, mantenimientos, alertas y auditoría.

Está hecha con Laravel 12, PHP 8.2 o superior, Blade, Vite, Alpine.js y Chart.js. En local usa SQLite. En producción usa PostgreSQL, sobre IIS en Windows.

Repositorio: https://github.com/DesarrolloInduma/Inventario

## Qué incluye

- Panel con indicadores del inventario y exportación CSV.
- Computadores, impresoras y cámaras, con alta, edición, baja y reactivación.
- Ficha del equipo, historial de cambios y bitácora de auditoría.
- Etiquetas QR pequeñas. Se pueden marcar varios equipos de la página e imprimirlos juntos en una hoja A4.
- Acta de entrega y actas adjuntas.
- Mantenimientos con PDF.
- Software licenciado y software libre, con asignación a equipos.
- Catálogos de marcas, modelos, tipos, ubicaciones y demás listas.
- Importación de inventario desde Excel (`.xlsx` / `.xlsm`), solo para administradores.
- Reportes de hardware, software y auditoría.
- Centro de alertas: equipo sin responsable, sin ubicación, mantenimiento, leasing, renovación y garantía.
- Correo diario de alertas cuando el SMTP está configurado.

Las sedes que se pueden asignar son **Sede Tesorito**, **Mi Casa Induma** y **PYP**.

El inventario no guarda precios ni moneda.

## Roles

| Rol | Qué puede hacer |
| --- | --- |
| `admin` | Crear, editar, dar de baja, importar Excel, ver el historial de alertas y enviar el correo de alertas. |
| `consulta` | Consultar el inventario. No ve la fecha de entrega ni la fecha de ingreso al inventario. |

En una instalación nueva con datos de demostración:

| Rol | Correo | Clave |
| --- | --- | --- |
| Administrador | `admin@inventario.local` | `admin123` |
| Consulta | `consulta@inventario.local` | `consulta123` |

Esas claves son solo para el entorno local. En producción hay que crear un administrador real y no usar `admin123`.

## Requisitos

- PHP 8.2 o superior, con las extensiones habituales de Laravel y `pdo_sqlite` en local, o `pdo_pgsql` en producción
- Composer
- Node.js y npm
- SQLite para desarrollo, PostgreSQL 16 para producción

## Instalación local

```bash
composer install
copy .env.example .env
php artisan key:generate
```

En `.env` deje `DB_CONNECTION=sqlite` y cree el archivo de la base si no existe:

```bash
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate --seed
npm install
npm run build
php artisan serve
```

La aplicación queda en http://127.0.0.1:8000.

En Windows, si `php` no está en el PATH, use la ruta del ejecutable, por ejemplo `C:\xampp\php\php.exe`.

Para trabajar con los estilos en caliente:

```bash
npm run dev
```

## Correo de alertas

Con `MAIL_MAILER=log` las alertas se ven en la aplicación y no se envían por correo.

Para un envío real, configure SMTP en `.env`. La contraseña del buzón va solo en `.env`, nunca en el repositorio ni en `.env.example`.

```env
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=smtp.office365.com
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS="inve_ti@induma.com.co"
MAIL_FROM_NAME="Inventario Ti Induma"

ALERT_WARN_DAYS=30
ALERT_CRITICAL_DAYS=15
ALERT_MANT_CICLO_DIAS=180
ALERT_EMAIL_ENABLED=true
ALERT_EMAIL_RECIPIENTS=practicante.infra@induma.com.co
ALERT_SCHEDULE_HOUR=7
```

Los destinatarios deben ser correos `@induma.com.co`.

```bash
php artisan alertas:notificar --dry-run
php artisan alertas:notificar
php artisan schedule:work
```

El envío programado es a las 7:00, hora de Bogotá (`ALERT_SCHEDULE_HOUR`). Cada ejecución **exitosa** de `alertas:notificar` guarda la fecha/hora en la tabla `alerta_scheduler_estado`. En `/alertas`, solo el administrador ve un aviso si pasaron más de 25 horas sin corrida exitosa (`ALERT_SCHEDULER_STALE_HOURS`).

Laravel no dispara el cron solo: hay que dejar un disparador externo. Opciones paso a paso:

### 1. Programador de tareas de Windows (recomendado en IIS)

1. Abra PowerShell **como Administrador**.
2. Vaya a la carpeta del proyecto.
3. Ejecute el script de registro:

```powershell
Set-ExecutionPolicy -Scope Process Bypass
.\scripts\register-alertas-scheduler.ps1
# o, si php no está en el PATH:
.\scripts\register-alertas-scheduler.ps1 -PhpPath "C:\xampp\php\php.exe"
```

También puede usar `scripts\register-alertas-scheduler.bat`.

4. Compruebe la tarea:

```powershell
schtasks /Query /TN InventarioInduma-LaravelSchedule /V /FO LIST
php artisan schedule:list
```

La tarea corre `php artisan schedule:run` **cada minuto**. Laravel decide si toca enviar alertas a la hora configurada. Para quitarla: `.\scripts\register-alertas-scheduler.ps1 -Unregister`.

### 2. NSSM con `schedule:work`

1. Descargue [NSSM](https://nssm.cc/) e instálelo en el PATH.
2. Registre un servicio que mantenga vivo el worker:

```bat
nssm install InventarioScheduleWork "C:\xampp\php\php.exe"
nssm set InventarioScheduleWork AppParameters "C:\ruta\Inventario\artisan schedule:work"
nssm set InventarioScheduleWork AppDirectory "C:\ruta\Inventario"
nssm set InventarioScheduleWork Start SERVICE_AUTO_START
nssm start InventarioScheduleWork
```

`schedule:work` no termina: NSSM lo reinicia si cae. No combine este servicio con la tarea cada minuto del punto 1 (basta uno de los dos).

### 3. Cron en Linux

```cron
* * * * * cd /var/www/inventario && php artisan schedule:run >> /dev/null 2>&1
```

O un proceso supervisado: `php artisan schedule:work`.

### 4. Docker (opcional, no cambia el despliegue actual)

El `docker-compose.yml` de la app sigue igual. Para añadir un sidecar de scheduler:

```bash
docker compose -f docker-compose.yml -f docker-compose.scheduler.yml up -d
```

Ese overlay levanta el servicio `scheduler` con `php artisan schedule:work` usando la misma imagen y `.env`. En producción IIS no es obligatorio.

Más detalle SMTP/Mailtrap: [docs/alertas-correo.md](docs/alertas-correo.md).

## Importar Excel

Un administrador entra a **Importar Excel** (`/importar-inventario`) o ejecuta:

```bash
php artisan inventario:import-excel ruta/al/archivo.xlsx
```

La columna de serial identifica el equipo: si ya existe, se actualiza. El mapeo de columnas está en [docs/mapeo-importacion-excel.md](docs/mapeo-importacion-excel.md).

## Pruebas

```bash
php artisan test
```

## Producción

Siga [docs/checklist-produccion.md](docs/checklist-produccion.md).

Resumen:

- PHP 8.2 o superior e IIS.
- PostgreSQL, no SQLite.
- `APP_ENV=production` y `APP_DEBUG=false`.
- `php artisan migrate --force`, sin `migrate:fresh` y sin el seed de demostración.
- `php artisan storage:link`.
- No subir `.env`.

## Licencia

Uso interno de INDUMA.
