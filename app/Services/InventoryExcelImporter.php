<?php

namespace App\Services;

use App\Models\Hardware;
use App\Models\Leasing;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Observaciones;
use App\Models\Procesador;
use App\Models\Propietario;
use App\Models\Proveedor;
use App\Models\Seguro;
use App\Models\Tipo;
use App\Models\Ubicacion;
use App\Models\UsuarioInv;
use Carbon\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

class InventoryExcelImporter
{
    /** @var array<string, list<string>> */
    private const HEADER_ALIASES = [
        'serial' => [
            'serial', 'serial computador', 'serial equipo', 'serial pc', 'hw serial',
            'n serial', 'nro serial', 'no serial', 'numero serial', 'número serial',
        ],
        'marca' => ['marca', 'brand'],
        'modelo' => ['modelo', 'model', 'modelo equipo'],
        'latitude' => ['latitude'],
        'procesador' => ['procesador', 'cpu', 'processor'],
        'velocidad' => ['velocidad', 'velocidad cpu', 'ghz', 'frecuencia'],
        'ram' => ['ram', 'memoria', 'memoria ram', 'hw ram'],
        'disco' => ['disco', 'disco duro', 'almacenamiento', 'ssd', 'hdd', 'hw disco duro'],
        'usuario_nombre' => [
            'a quien pertenece', 'usuario', 'nombre usuario', 'usuario nombre',
            'nombre', 'colaborador', 'asignado a',
        ],
        'usuario_id' => ['usuario id', 'id usuario', 'codigo usuario', 'código usuario', 'usuarioinvid'],
        'correo' => ['correo', 'email', 'mail', 'e mail', 'usuario correo', 'correo usuario'],
        'cargo' => ['cargo', 'puesto', 'usuario cargo'],
        'area' => ['area', 'área', 'area usuario', 'departamento'],
        'fecha_entrega' => [
            'fecha de entrega', 'fecha entrega', 'fecha de entrega mm/dd/aa',
            'fecha entrega mm/dd/aa', 'hw fechaentrega',
        ],
        'fecha_recepcion' => [
            'fecha recepcion', 'fecha recepción', 'fecha resepcion',
            'fecha recepcion mm/dd/aa', 'fecha resepcion mm/dd/aa',
            'fecha de recepcion', 'fecha de recepción',
        ],
        'fecha_compra' => ['fecha compra', 'fecha de compra', 'hw fechacompra'],
        'fecha_ingreso' => [
            'fecha ingreso', 'fecha de ingreso', 'fecha ingreso inventario',
            'fecha de ingreso al inventario', 'hw fechaingresoinventario',
        ],
        'serial_cargador' => ['serial cargador', 'cargador', 'hw serial cargador'],
        'estado' => ['estado', 'estado fisico', 'estado físico', 'hw estado'],
        'nombre_equipo' => ['nombre equipo', 'hw nombre', 'hostname', 'nombre del equipo'],
        'computador' => ['computador', 'equipo', 'descripcion equipo', 'descripción equipo'],
        'tipo' => ['tipo', 'tipo hardware', 'tipo equipo'],
        'entregado' => ['entregado', 'resivido', 'recibido', 'revisado'],
        'observacion' => ['nota adicional', 'nota', 'observacion', 'observación', 'observaciones', 'comentarios'],
        'leasing' => ['leasing', 'contrato', 'contrato leasing', 'leasing key'],
        'activo' => ['activo', 'en inventario'],
        'placa' => ['placa', 'hw placa'],
        'mac_ethernet' => ['mac ethernet', 'mac lan'],
        'mac_wireless' => ['mac wireless', 'mac wifi', 'mac wi fi'],
        // Checklist → observación (no columnas 1:1)
        'chk_carcasa' => ['carcasa'],
        'chk_pantalla' => ['pantalla'],
        'chk_teclado' => ['teclado'],
        'chk_touchpad' => ['touchpad'],
        'chk_camara' => ['camara', 'cámara'],
        'chk_puertos' => ['puertos'],
        'chk_bisagras' => ['bisagras'],
    ];

    /** Headers intentionally ignored (product decisions / no 1:1 field). */
    private const IGNORED_HEADERS = [
        'n', 'nº', 'n.º', 'no', 'numero', 'número', 'item',
        'orden de atencionn', 'orden de atencion', 'orden de atención',
        'valor', 'valor compra', 'valor venta', 'precio', 'costo', 'moneda',
        'fecha vencimiento', 'fin leasing', 'fecha fin leasing', 'garantia', 'garantía',
        'estado revision', 'estado - revision', 'estado - revisión',
        'lote', 'sources',
    ];

    private array $usedEmails = [];

    private array $usedUserIds = [];

    /**
     * @return array{
     *   created:int,
     *   updated:int,
     *   skipped:list<array{sheet:string,row:int,reason:string}>,
     *   errors:list<array{sheet:string,row:int,serial:?string,message:string}>,
     *   observations:int,
     *   sheets:list<string>,
     *   mapped_headers:array<string,string>,
     *   unmapped_headers:list<string>,
     *   ignored_headers:list<string>
     * }
     */
    public function import(string $absolutePath): array
    {
        $reader = IOFactory::createReaderForFile($absolutePath);
        $reader->setReadDataOnly(true);
        if (method_exists($reader, 'setIncludeCharts')) {
            $reader->setIncludeCharts(false);
        }
        $spreadsheet = $reader->load($absolutePath);

        $this->ensureBaseCatalogs();

        $report = [
            'created' => 0,
            'updated' => 0,
            'skipped' => [],
            'errors' => [],
            'observations' => 0,
            'sheets' => [],
            'mapped_headers' => [],
            'unmapped_headers' => [],
            'ignored_headers' => [],
        ];

        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            $sheetName = $sheet->getTitle();
            $report['sheets'][] = $sheetName;
            $this->importSheet($sheet, $sheetName, $report);
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        $report['unmapped_headers'] = array_values(array_unique($report['unmapped_headers']));
        $report['ignored_headers'] = array_values(array_unique($report['ignored_headers']));
        sort($report['unmapped_headers']);
        sort($report['ignored_headers']);

        return $report;
    }

    private function importSheet(Worksheet $sheet, string $sheetName, array &$report): void
    {
        $highestRow = (int) $sheet->getHighestDataRow();
        $highestCol = $sheet->getHighestDataColumn();
        $highestColIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestCol);

        if ($highestRow < 1 || $highestColIndex < 1) {
            return;
        }

        [$headerRow, $map, $rawHeaders] = $this->detectHeaderRow($sheet, $highestRow, $highestColIndex);
        if ($headerRow === null || $map === []) {
            $report['skipped'][] = [
                'sheet' => $sheetName,
                'row' => 0,
                'reason' => 'No se detectó fila de encabezados con columna de serial.',
            ];

            return;
        }

        foreach ($map as $field => $col) {
            $label = $rawHeaders[$col] ?? "col{$col}";
            $report['mapped_headers'][$label] = $field;
        }

        $mappedCols = array_values($map);
        foreach ($rawHeaders as $col => $label) {
            $norm = $this->normalizeHeader($label);
            if ($norm === '' || in_array($col, $mappedCols, true)) {
                continue;
            }
            if ($this->isIgnoredHeader($norm)) {
                $report['ignored_headers'][] = $label;
            } else {
                $report['unmapped_headers'][] = $label;
            }
        }

        $dataStart = $headerRow + 1;
        // Skip checklist sub-header row when present (carcasa/pantalla under "ESTADO - REVISION").
        if ($this->looksLikeChecklistSubHeader($sheet, $dataStart, $highestColIndex)) {
            $dataStart++;
        }

        $leasingHint = $this->leasingHintFromSheetName($sheetName);

        for ($row = $dataStart; $row <= $highestRow; $row++) {
            $cells = [];
            for ($col = 1; $col <= $highestColIndex; $col++) {
                $cells[$col] = $sheet->getCell([$col, $row])->getCalculatedValue();
            }

            if ($this->rowIsEmpty($cells)) {
                continue;
            }

            try {
                $result = $this->upsertRow($cells, $map, $sheetName, $row, $leasingHint);
                if ($result['status'] === 'created') {
                    $report['created']++;
                } elseif ($result['status'] === 'updated') {
                    $report['updated']++;
                } elseif ($result['status'] === 'skipped') {
                    $report['skipped'][] = [
                        'sheet' => $sheetName,
                        'row' => $row,
                        'reason' => $result['reason'] ?? 'Fila omitida',
                    ];
                }
                $report['observations'] += (int) ($result['observations'] ?? 0);
            } catch (Throwable $e) {
                $serial = $this->mappedString($cells, $map, 'serial');
                $report['errors'][] = [
                    'sheet' => $sheetName,
                    'row' => $row,
                    'serial' => $serial !== '' ? $serial : null,
                    'message' => $e->getMessage(),
                ];
            }
        }
    }

    /**
     * @return array{0:?int,1:array<string,int>,2:array<int,string>}
     */
    private function detectHeaderRow(Worksheet $sheet, int $highestRow, int $highestColIndex): array
    {
        $scanLimit = min($highestRow, 15);

        for ($row = 1; $row <= $scanLimit; $row++) {
            $raw = [];
            for ($col = 1; $col <= $highestColIndex; $col++) {
                $raw[$col] = trim((string) ($sheet->getCell([$col, $row])->getValue() ?? ''));
            }

            $map = [];
            foreach ($raw as $col => $label) {
                $field = $this->resolveField($label);
                if ($field !== null && ! isset($map[$field])) {
                    $map[$field] = $col;
                }
            }

            if (isset($map['serial'])) {
                return [$row, $map, $raw];
            }
        }

        return [null, [], []];
    }

    private function resolveField(string $label): ?string
    {
        $norm = $this->normalizeHeader($label);
        if ($norm === '') {
            return null;
        }

        foreach (self::HEADER_ALIASES as $field => $aliases) {
            if (in_array($norm, $aliases, true)) {
                return $field;
            }
        }

        return null;
    }

    private function normalizeHeader(string $value): string
    {
        $value = Str::of($value)
            ->lower()
            ->ascii()
            ->replaceMatches('/[\r\n]+/', ' ')
            ->replace(['_', '-', '/', '\\', '.', ':', ';', '(', ')', '[', ']'], ' ')
            ->replaceMatches('/\s+/', ' ')
            ->trim()
            ->toString();

        return $value;
    }

    private function isIgnoredHeader(string $norm): bool
    {
        foreach (self::IGNORED_HEADERS as $ignored) {
            if ($norm === $ignored || Str::startsWith($norm, $ignored.' ')) {
                return true;
            }
        }

        // Valor* columns are never imported (product: no purchase/sale value).
        if (Str::startsWith($norm, 'valor') || Str::contains($norm, 'precio') || Str::contains($norm, 'moneda')) {
            return true;
        }

        return false;
    }

    private function looksLikeChecklistSubHeader(Worksheet $sheet, int $row, int $highestColIndex): bool
    {
        $labels = [];
        for ($col = 1; $col <= $highestColIndex; $col++) {
            $v = trim((string) ($sheet->getCell([$col, $row])->getValue() ?? ''));
            if ($v !== '') {
                $labels[] = $this->normalizeHeader($v);
            }
        }
        if ($labels === []) {
            return false;
        }

        $checklist = ['carcasa', 'pantalla', 'teclado', 'touchpad', 'camara', 'puertos', 'bisagras'];
        $hits = count(array_intersect($labels, $checklist));

        return $hits >= 3 && ! in_array('serial', $labels, true) && ! in_array('serial computador', $labels, true);
    }

    /**
     * @param  array<int, mixed>  $cells
     * @param  array<string, int>  $map
     * @return array{status:string,reason?:string,observations?:int}
     */
    private function upsertRow(array $cells, array $map, string $sheetName, int $row, ?string $leasingHint): array
    {
        $serial = Str::upper(trim($this->mappedString($cells, $map, 'serial')));
        $serial = preg_replace('/\s+/', '', $serial) ?? $serial;

        if ($serial === '') {
            return ['status' => 'skipped', 'reason' => 'Sin serial de equipo'];
        }

        $marcaNombre = $this->mappedString($cells, $map, 'marca');
        $modeloNombre = $this->mappedString($cells, $map, 'modelo');
        $computador = $this->mappedString($cells, $map, 'computador');
        $tipoNombre = $this->mappedString($cells, $map, 'tipo');

        if ($modeloNombre === '' && isset($map['latitude'])) {
            $lat = $this->mappedString($cells, $map, 'latitude');
            if ($lat !== '') {
                $modeloNombre = Str::startsWith(Str::lower($lat), 'latitude')
                    ? $lat
                    : 'Latitude '.$lat;
            }
        }

        if ($marcaNombre === '' && $computador !== '') {
            if (preg_match('/\b(dell|hp|lenovo|asus|acer|apple)\b/i', $computador, $m)) {
                $marcaNombre = Str::title($m[1]);
            }
        }
        if ($tipoNombre === '' && $computador !== '') {
            if (preg_match('/port[aá]til/i', $computador)) {
                $tipoNombre = 'Portátil';
            } elseif (preg_match('/escritorio|desktop/i', $computador)) {
                $tipoNombre = 'Escritorio';
            } elseif (preg_match('/impresora/i', $computador)) {
                $tipoNombre = 'Impresora';
            } elseif (preg_match('/c[aá]mara/i', $computador)) {
                $tipoNombre = 'Cámara';
            }
        }

        [$modeloNombre, $marcaId] = $this->resolveModeloYMarca($modeloNombre, $marcaNombre);
        $modeloId = Modelo::firstOrCreate(
            ['Nombre' => $modeloNombre, 'MarcaID' => $marcaId],
            ['Nombre' => $modeloNombre, 'MarcaID' => $marcaId]
        )->ModeloID;

        $tipoId = $this->ensureTipo($tipoNombre !== '' ? $tipoNombre : 'Portátil');

        $procNombre = $this->normalizeProcesador($this->mappedString($cells, $map, 'procesador'));
        $procVel = $this->mappedString($cells, $map, 'velocidad');
        $procesadorId = null;
        if ($procNombre !== '') {
            $procesadorId = Procesador::firstOrCreate(
                [
                    'Nombre' => Str::limit($procNombre, 50, ''),
                    'Velocidad' => $procVel !== '' ? Str::limit($procVel, 10, '') : null,
                ],
                [
                    'Nombre' => Str::limit($procNombre, 50, ''),
                    'Velocidad' => $procVel !== '' ? Str::limit($procVel, 10, '') : null,
                ]
            )->ProcesadorID;
        }

        $usuarioNombreRaw = $this->mappedString($cells, $map, 'usuario_nombre');
        [$usuarioNombre, $areaFromName] = $this->splitUsuarioYCaja($usuarioNombreRaw);
        $area = $this->normalizeArea($this->mappedString($cells, $map, 'area') ?: $areaFromName);
        $correo = $this->mappedString($cells, $map, 'correo');
        $cargo = $this->mappedString($cells, $map, 'cargo');
        $usuarioIdHint = $this->mappedString($cells, $map, 'usuario_id');

        $usuarioId = $this->ensureUsuario(
            $usuarioIdHint !== '' ? $usuarioIdHint : ($usuarioNombre !== '' ? $usuarioNombre : 'EQ-'.$serial),
            $usuarioNombre !== '' ? $usuarioNombre : 'Sin asignar',
            $correo !== '' ? $correo : '',
            $area,
            $cargo !== '' ? $cargo : 'Colaborador'
        );

        $ubicacionId = $this->ensureUbicacion($area);

        $fechaEntrega = $this->parseDate($this->mappedValue($cells, $map, 'fecha_entrega'));
        $fechaRecepcion = $this->parseDate($this->mappedValue($cells, $map, 'fecha_recepcion'));
        $fechaCompra = $this->parseDate($this->mappedValue($cells, $map, 'fecha_compra'));
        $fechaIngreso = $this->parseDate($this->mappedValue($cells, $map, 'fecha_ingreso'));

        // Preferencias: entrega = préstamo; ingreso separado; recepción/compra no se mezclan con entrega.
        if ($fechaEntrega === null && $fechaRecepcion !== null && ! isset($map['fecha_entrega'])) {
            // Hojas "anteriores" solo traen recepción → también como entrega (día del préstamo histórico).
            $fechaEntrega = $fechaRecepcion;
        }
        if ($fechaCompra === null && $fechaRecepcion !== null) {
            $fechaCompra = $fechaRecepcion;
        }

        $estado = $this->mappedString($cells, $map, 'estado');
        if ($estado === '') {
            $estado = 'Bueno';
        }

        $nombreEquipo = $this->mappedString($cells, $map, 'nombre_equipo');
        if ($nombreEquipo === '') {
            $shortModel = preg_replace('/\s+/', '', $modeloNombre) ?: 'EQ';
            $nombreEquipo = 'INDUMA-'.Str::limit($shortModel, 20, '').'-'.$serial;
        }

        $entregadoRaw = $this->mappedString($cells, $map, 'entregado');
        $revisado = $this->parseBoolish($entregadoRaw);
        $activoRaw = $this->mappedString($cells, $map, 'activo');
        $activo = $activoRaw === '' ? true : (bool) $this->parseBoolish($activoRaw);

        $leasingId = $this->resolveLeasingId(
            $this->mappedString($cells, $map, 'leasing'),
            $leasingHint
        );

        $payload = [
            'Hw_Nombre' => Str::limit($nombreEquipo, 50, ''),
            'Hw_Serial_Cargador' => isset($map['serial_cargador'])
                ? Str::limit($this->mappedString($cells, $map, 'serial_cargador'), 50, '') ?: null
                : null,
            'Hw_Placa' => isset($map['placa'])
                ? Str::limit($this->mappedString($cells, $map, 'placa'), 50, '') ?: null
                : null,
            'ProcesadorID' => $procesadorId,
            'Hw_Ram' => isset($map['ram'])
                ? Str::limit($this->normalizeCapacity($this->mappedString($cells, $map, 'ram')), 50, '') ?: null
                : null,
            'Hw_Disco_Duro' => isset($map['disco'])
                ? Str::limit($this->normalizeCapacity($this->mappedString($cells, $map, 'disco'), 'SSD '), 50, '') ?: null
                : null,
            'Hw_FechaCompra' => $fechaCompra,
            'Hw_FechaEntrega' => $fechaEntrega,
            'Hw_FechaIngresoInventario' => $fechaIngreso,
            'TipoID' => $tipoId,
            'ModeloID' => $modeloId,
            'MonitorID' => null,
            'UsuarioInvID' => $usuarioId,
            'PropietarioID' => Propietario::query()->value('PropietarioID'),
            'ProveedorID' => Proveedor::query()->value('ProveedorID') ?? 'PROV001',
            'LeasingID' => $leasingId,
            'UbicacionId' => $ubicacionId,
            'SeguroID' => Seguro::query()->value('SeguroID'),
            'Revisado' => $revisado,
            'Activo' => $activo,
            'Hw_Estado' => Str::limit($estado, 50, ''),
            'MacEthernet' => isset($map['mac_ethernet'])
                ? Str::limit($this->mappedString($cells, $map, 'mac_ethernet'), 50, '') ?: null
                : null,
            'MacWireless' => isset($map['mac_wireless'])
                ? Str::limit($this->mappedString($cells, $map, 'mac_wireless'), 50, '') ?: null
                : null,
        ];

        // On update, do not wipe fields that the sheet did not provide.
        $existing = Hardware::find($serial);
        if ($existing) {
            $payload = $this->mergePreservingMissing($existing, $payload, $map);
            $existing->fill($payload)->save();
            $status = 'updated';
        } else {
            Hardware::create(array_merge(['Hw_Serial' => $serial], $payload));
            $status = 'created';
        }

        $obsParts = [];
        $nota = $this->mappedString($cells, $map, 'observacion');
        if ($nota !== '') {
            $obsParts[] = $nota;
        }
        foreach (['chk_carcasa', 'chk_pantalla', 'chk_teclado', 'chk_touchpad', 'chk_camara', 'chk_puertos', 'chk_bisagras'] as $chk) {
            if (! isset($map[$chk])) {
                continue;
            }
            $val = $this->mappedString($cells, $map, $chk);
            if ($val === '' || $this->isGoodChecklist($val)) {
                continue;
            }
            $label = Str::after($chk, 'chk_');
            $obsParts[] = Str::title($label).': '.$val;
        }

        $observations = 0;
        if ($obsParts !== []) {
            $detalle = Str::limit(implode(' | ', $obsParts), 300, '');
            $already = Observaciones::query()
                ->where('Hw_Serial', $serial)
                ->where('Observacion_Detalle', $detalle)
                ->exists();
            if (! $already) {
                Observaciones::create([
                    'Observacion_Detalle' => $detalle,
                    'Observacion_Fecha' => $fechaEntrega ?? $fechaCompra ?? now()->toDateString(),
                    'Hw_Serial' => $serial,
                ]);
                $observations = 1;
            }
        }

        return ['status' => $status, 'observations' => $observations];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, int>  $map
     * @return array<string, mixed>
     */
    private function mergePreservingMissing(Hardware $existing, array $payload, array $map): array
    {
        $optional = [
            'Hw_Serial_Cargador' => 'serial_cargador',
            'Hw_Placa' => 'placa',
            'ProcesadorID' => 'procesador',
            'Hw_Ram' => 'ram',
            'Hw_Disco_Duro' => 'disco',
            'Hw_FechaCompra' => 'fecha_compra',
            'Hw_FechaEntrega' => 'fecha_entrega',
            'Hw_FechaIngresoInventario' => 'fecha_ingreso',
            'MacEthernet' => 'mac_ethernet',
            'MacWireless' => 'mac_wireless',
        ];

        foreach ($optional as $column => $field) {
            $hasField = isset($map[$field])
                || ($field === 'fecha_compra' && (isset($map['fecha_recepcion']) || isset($map['fecha_compra'])))
                || ($field === 'fecha_entrega' && (isset($map['fecha_entrega']) || isset($map['fecha_recepcion'])))
                || ($field === 'procesador' && isset($map['velocidad']));

            if (! $hasField) {
                unset($payload[$column]);
                continue;
            }

            if (($payload[$column] ?? null) === null || $payload[$column] === '') {
                unset($payload[$column]);
            }
        }

        return $payload;
    }

    private function ensureBaseCatalogs(): void
    {
        Tipo::firstOrCreate(['Nombre' => 'Portátil']);
        Marca::firstOrCreate(['Nombre' => 'Dell']);
        Marca::firstOrCreate(['Nombre' => 'Acer']);
        Propietario::firstOrCreate(['Nombre' => 'INDUMA']);
        Proveedor::firstOrCreate(
            ['ProveedorID' => 'PROV001'],
            ['ProveedorID' => 'PROV001', 'Nombre' => 'Distribuidor Tecnológico S.A.S.']
        );
        Seguro::firstOrCreate(
            ['SeguroID' => 1],
            ['SeguroID' => 1, 'Seguro_Nombre' => 'Póliza todo riesgo']
        );
        Ubicacion::firstOrCreate(['UbicacionNombre' => 'Sede Principal']);
        Leasing::firstOrCreate(
            ['Contrato' => 'CTR-IMPORT-GEN'],
            [
                'Entidad' => 'Leasing importación',
                'Contrato' => 'CTR-IMPORT-GEN',
                'FechaInicio' => now()->toDateString(),
                'FechaVencimiento' => now()->addYears(3)->toDateString(),
                'ValorTotal' => null,
                'CanonArrendamiento' => null,
            ]
        );
    }

    private function ensureTipo(string $nombre): int
    {
        $nombre = Str::limit(trim($nombre), 50, '');
        if ($nombre === '') {
            $nombre = 'Portátil';
        }

        return (int) Tipo::firstOrCreate(['Nombre' => $nombre])->TipoID;
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function resolveModeloYMarca(string $modelo, string $marca): array
    {
        $modelo = trim($modelo);
        $marca = trim($marca);
        $lower = Str::lower($modelo);

        if (Str::contains($lower, 'essential') || Str::contains($lower, 'essencial')) {
            $marcaAcerId = (int) Marca::firstOrCreate(['Nombre' => 'Acer'])->MarcaID;

            return ['Essential 15', $marcaAcerId];
        }

        if ($modelo === '' && Str::contains(Str::lower($marca), 'dell')) {
            $modelo = 'Latitude 3420';
        }
        if ($modelo === '') {
            $modelo = 'Sin modelo';
        }

        if (Str::contains($lower, 'inspiron')) {
            $modelo = 'Inspiron 14';
        } elseif (preg_match('/latitude\s*3420|\b3420\b/i', $modelo)) {
            $modelo = 'Latitude 3420';
        } elseif (Str::contains($lower, 'pro max')) {
            $modelo = 'PRO MAX 14';
        }

        if ($marca === '') {
            $marca = 'Dell';
        }

        $marcaId = (int) Marca::firstOrCreate(
            ['Nombre' => Str::limit($marca, 50, '')],
            ['Nombre' => Str::limit($marca, 50, '')]
        )->MarcaID;

        return [Str::limit($modelo, 50, ''), $marcaId];
    }

    private function normalizeProcesador(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('/^core\s*([57])\s*150u$/i', $value, $m)) {
            return 'Intel Core '.$m[1].' 150U';
        }
        if (preg_match('/^core\s+/i', $value) && ! preg_match('/intel/i', $value)) {
            return 'Intel '.Str::title($value);
        }

        return $value;
    }

    private function normalizeCapacity(string $value, string $prefixIfBareNumber = ''): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('/^\d+\s*gb$/i', $value)) {
            return strtoupper(str_replace(' ', '', $value));
        }
        if (preg_match('/^\d+$/', $value) && $prefixIfBareNumber !== '') {
            return trim($prefixIfBareNumber.$value.' GB');
        }
        if (preg_match('/^\d+$/', $value)) {
            return $value.' GB';
        }

        return $value;
    }

    private function ensureUsuario(string $rawId, string $nombre, string $correo, ?string $area, string $cargo): string
    {
        $id = Str::upper(Str::limit(preg_replace('/[^A-Za-z0-9]/', '', $rawId) ?: 'USUARIO', 30, ''));
        $nombre = Str::limit(trim($nombre) !== '' ? trim($nombre) : 'Sin asignar', 50, '');
        $correo = $this->uniqueEmail($correo, $id);
        $area = $area ? Str::limit($area, 50, '') : null;

        if (isset($this->usedUserIds[$id])) {
            $existing = UsuarioInv::find($id);
            if ($existing && Str::lower((string) $existing->UsuarioInvNombre) !== Str::lower($nombre)) {
                $suffix = substr(md5($nombre.$id), 0, 4);
                $id = Str::limit(substr($id, 0, 26).$suffix, 30, '');
            }
        }
        $this->usedUserIds[$id] = true;

        UsuarioInv::updateOrCreate(
            ['UsuarioInvID' => $id],
            [
                'UsuarioInvNombre' => $nombre,
                'UsuarioInvCargo' => Str::limit($cargo, 50, ''),
                'UsuarioInvCorreo' => Str::limit($correo, 50, ''),
                'UsuarioInvArea' => $area,
            ]
        );

        return $id;
    }

    private function ensureUbicacion(?string $area): ?int
    {
        if ($area === null || trim($area) === '') {
            return Ubicacion::where('UbicacionNombre', 'Sede Principal')->value('UbicacionId');
        }

        $clean = preg_replace('/^\(CAJA\d+\)\s*/i', '', $area) ?? $area;
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);
        $short = Str::limit($clean, 20, '');

        return Ubicacion::firstOrCreate(
            ['UbicacionNombre' => $short],
            ['UbicacionNombre' => $short]
        )->UbicacionId;
    }

    private function normalizeArea(?string $area): ?string
    {
        if ($area === null) {
            return null;
        }
        $area = trim($area);
        if ($area === '') {
            return null;
        }

        $map = [
            'abstecimiento' => 'Abastecimiento',
            'finnciera' => 'Financiera',
            'calidad' => 'Calidad',
            'comercial' => 'Comercial',
            'mercadeo' => 'Mercadeo',
            'produccion' => 'Produccion',
            'tpm' => 'TPM',
            'desarrollo e inovacion' => 'Desarrollo E innovacion',
            'suministro' => 'Suministro',
            't.m' => 'T.M',
            'taller' => 'Taller',
            'ti' => 'TI',
        ];

        $key = Str::lower($area);
        $key = preg_replace('/^\(caja\d+\)\s*/i', '', $key) ?? $key;
        $key = trim($key);

        if (isset($map[$key])) {
            $prefix = '';
            if (preg_match('/^(\(CAJA\d+\))\s*/i', $area, $m)) {
                $prefix = $m[1].' ';
            }

            return trim($prefix.$map[$key]);
        }

        return $area;
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function splitUsuarioYCaja(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return ['', null];
        }

        $area = null;
        if (preg_match('/^(.*?)\s*\((CAJA\d+)\)\s*$/i', $raw, $m)) {
            $raw = trim($m[1]);
            $area = '('.$m[2].')';
        } elseif (preg_match('/^(.*?)\((CAJA\d+)\)(.*)$/i', $raw, $m)) {
            $raw = trim($m[1].' '.$m[3]);
            $area = '('.$m[2].')';
        }

        // Drop trailing free-text notes glued to the name.
        $raw = preg_replace('/\b(esta en|está en|pyp)\b.*$/iu', '', $raw) ?? $raw;

        return [trim($raw), $area];
    }

    private function uniqueEmail(string $correo, string $fallbackId): string
    {
        $correo = Str::lower(trim($correo));
        if ($correo === '' || ! str_contains($correo, '@')) {
            $local = Str::lower(preg_replace('/[^a-z0-9]/', '', $fallbackId) ?: 'usuario');
            $correo = Str::limit($local, 40, '').'@induma.com';
        }
        [$local, $domain] = array_pad(explode('@', $correo, 2), 2, 'induma.com');
        $domain = $domain !== '' ? $domain : 'induma.com';
        if (! Str::endsWith($domain, 'induma.com')) {
            $domain = 'induma.com';
        }
        $local = preg_replace('/[^a-z0-9._-]/', '', $local) ?: Str::lower($fallbackId);
        $candidate = $local.'@'.$domain;
        $n = 1;
        while (isset($this->usedEmails[$candidate]) || UsuarioInv::where('UsuarioInvCorreo', $candidate)->where('UsuarioInvID', '!=', $fallbackId)->exists()) {
            $n++;
            $candidate = Str::limit($local, 40, '').$n.'@'.$domain;
        }
        $this->usedEmails[$candidate] = true;

        return $candidate;
    }

    private function resolveLeasingId(?string $fromCell, ?string $sheetHint): int
    {
        $raw = trim((string) $fromCell);
        if ($raw !== '') {
            $leasing = Leasing::firstOrCreate(
                ['Contrato' => Str::limit($raw, 50, '')],
                [
                    'Entidad' => Str::limit($raw, 50, ''),
                    'Contrato' => Str::limit($raw, 50, ''),
                    'FechaInicio' => now()->toDateString(),
                    'FechaVencimiento' => now()->addYears(3)->toDateString(),
                    'ValorTotal' => null,
                    'CanonArrendamiento' => null,
                ]
            );

            return (int) $leasing->LeasingID;
        }

        if ($sheetHint) {
            $map = [
                'leasing1' => ['Contrato' => 'CTR-DELL-L1', 'Entidad' => 'Leasing Dell L1'],
                'leasing2' => ['Contrato' => 'CTR-DELL-L2', 'Entidad' => 'Leasing Dell L2'],
                'leasing_general' => ['Contrato' => 'CTR-DELL-GEN', 'Entidad' => 'Leasing Dell Gen'],
            ];
            if (isset($map[$sheetHint])) {
                $def = $map[$sheetHint];

                return (int) Leasing::firstOrCreate(
                    ['Contrato' => $def['Contrato']],
                    array_merge($def, [
                        'FechaInicio' => '2024-01-01',
                        'FechaVencimiento' => '2027-12-31',
                        'ValorTotal' => null,
                        'CanonArrendamiento' => null,
                    ])
                )->LeasingID;
            }
        }

        return (int) Leasing::where('Contrato', 'CTR-IMPORT-GEN')->value('LeasingID');
    }

    private function leasingHintFromSheetName(string $name): ?string
    {
        $n = Str::lower($name);
        if (Str::contains($n, 'general')) {
            return 'leasing_general';
        }
        if (Str::contains($n, 'leasing 2') || Str::contains($n, 'leasing2')) {
            return 'leasing2';
        }
        if (Str::contains($n, 'leasing 1') || Str::contains($n, 'leasing1')) {
            return 'leasing1';
        }

        return null;
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance(\DateTime::createFromInterface($value))->toDateString();
        }
        if (is_numeric($value)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
            } catch (Throwable) {
                return null;
            }
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'm-d-Y', 'd/m/y', 'm/d/y'] as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $value);
                if ($dt !== false) {
                    return $dt->toDateString();
                }
            } catch (Throwable) {
                // try next
            }
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function parseBoolish(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value === 1;
        }
        $v = Str::lower(trim((string) $value));

        return in_array($v, ['1', 'true', 'verdadero', 'si', 'sí', 'yes', 'x', 'ok'], true);
    }

    private function isGoodChecklist(string $value): bool
    {
        $v = Str::lower(trim($value));

        return in_array($v, ['ok', 'bueno', 'bien', 'si', 'sí', 'n/a', 'na', '-', ''], true)
            || Str::contains($v, 'buen estado');
    }

    /**
     * @param  array<int, mixed>  $cells
     * @param  array<string, int>  $map
     */
    private function mappedValue(array $cells, array $map, string $field): mixed
    {
        if (! isset($map[$field])) {
            return null;
        }

        return $cells[$map[$field]] ?? null;
    }

    /**
     * @param  array<int, mixed>  $cells
     * @param  array<string, int>  $map
     */
    private function mappedString(array $cells, array $map, string $field): string
    {
        return $this->cellString($this->mappedValue($cells, $map, $field));
    }

    private function cellString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance(\DateTime::createFromInterface($value))->toDateString();
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return trim((string) $value);
    }

    /**
     * @param  array<int, mixed>  $cells
     */
    private function rowIsEmpty(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($this->cellString($cell) !== '') {
                return false;
            }
        }

        return true;
    }
}
