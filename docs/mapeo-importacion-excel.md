# Mapeo Excel → Inventario

Guía de la carga admin en **Importar Excel** (`/importar-inventario`).  
También: `php artisan inventario:import-excel ruta/al/archivo.xlsx`.

## Cómo usar (UI)

1. Inicie sesión como **admin**.
2. Vaya a **Configuración → Importar Excel**, o en Computadores pulse **Importar Excel**.
3. Suba un `.xlsx` / `.xlsm` (máx. 10 MB).
4. Revise el resumen: creados / actualizados / omitidos / errores y encabezados mapeados.

## Reglas

| Preferencia | Comportamiento |
|-------------|----------------|
| Sin valor compra/venta | Columnas `Valor*`, `Precio`, `Moneda` se **ignoran** |
| Correo `@induma.com.co` | Dominios externos se reescriben a `@induma.com.co` |
| Essential 15 | Modelo **Acer** (nunca marca) |
| `Hw_FechaEntrega` | Día del **préstamo** |
| `Hw_FechaIngresoInventario` | Campo **aparte** si viene en el Excel |
| Fechas en show | Solo visibles para **admin** (sin cambio en esta feature) |
| Upsert | Clave = `Hw_Serial` (sin espacios, mayúsculas) |
| Catálogos | Crea Marca / Modelo / Tipo / Procesador / Usuario / Ubicación / Leasing si faltan |

## Tabla de mapeo (encabezados flexibles en español)

| Concepto Excel (ejemplos de encabezado) | Campo destino |
|-----------------------------------------|---------------|
| Serial, Serie, Serial computador, Serial equipo | `Hardware.Hw_Serial` |
| Marca | `Modelo.MarcaID` → `Marca` |
| Modelo, Latitude (valor 3420 → Latitude 3420) | `Modelo.Nombre` |
| Computador (`PORTATIL DELL`) | Infiere tipo/marca si faltan |
| Tipo | `Tipo.Nombre` |
| Procesador / CPU | `Procesador.Nombre` |
| Velocidad / GHz | `Procesador.Velocidad` |
| RAM / Memoria | `Hardware.Hw_Ram` |
| Disco duro / SSD | `Hardware.Hw_Disco_Duro` |
| Serial cargador | `Hardware.Hw_Serial_Cargador` |
| A quien pertenece / Usuario / Usuario asignado | `UsuarioInv` + `Hardware.UsuarioInvID` |
| Correo / Email | `UsuarioInv.UsuarioInvCorreo` |
| Cargo | `UsuarioInv.UsuarioInvCargo` |
| Área | `UsuarioInv.UsuarioInvArea` + `Ubicacion` |
| Fecha de entrega | `Hardware.Hw_FechaEntrega` |
| Fecha recepción / compra | `Hw_FechaCompra` (y entrega si no hay columna de entrega) |
| Fecha ingreso (al inventario) | `Hardware.Hw_FechaIngresoInventario` |
| Estado | `Hardware.Hw_Estado` |
| Entregado / Recibido / Revisado | `Hardware.Revisado` |
| Nota / Observación | `Observaciones` |
| Carcasa, Pantalla, Teclado… (checklist) | Concatenado en `Observaciones` si no está “en buen estado” |
| Leasing / Contrato | `Leasing` (sin montos) |
| Nombre equipo | `Hardware.Hw_Nombre` |

## Libro `Inventario_Tecnologia_Actu.xlsx`

- Hojas auxiliares **Inicio / Resumen / Listas** se omiten.
- Filas con “EJEMPLO” en observaciones se omiten.
- `Serie` = serial del equipo; `Estado` (Activo / En reparación / En bodega / Dado de baja) → `Hw_Estado` y `Activo`.
- El nombre de la hoja aporta el **tipo** (Portátiles → Portátil, etc.) si no hay columna de tipo.
- `Dell Inc.` se normaliza a **Dell**; `DOMINIO\usuario` → nombre + correo `@induma.com.co`.

## No mapeado a propósito

- Valores económicos / moneda  
- Fin de leasing / garantía → no van a hardware (el leasing solo guarda contrato/fechas de contrato si se indica)  
- Orden de atención, N.º de fila  
- Caja física como entidad (queda prefijo en área/ubicación)
- SO, antivirus, IP, batería, mantenimientos, IMEI, RAID, etc. (sin campo 1:1 en el modelo actual)

Si aparece un encabezado en **“no mapeados”** y cree que debería importarse, hay que decidir producto antes de ampliar el mapa.
