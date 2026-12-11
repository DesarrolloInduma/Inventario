<?php

namespace App\Http\Controllers;

use App\Models\Hardware;
use App\Models\Mantenimiento;
use App\Models\MantenimientoFoto;
use App\Models\Tecnico;
use App\Models\Ubicacion;
use App\Services\HardwareBitacora;
use App\Services\MantenimientoEstados;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MantenimientoController extends Controller
{
    private const CHECKS = [
        'RFE' => 'Revisión física y externa',
        'ST' => 'Software instalado',
        'STYM' => 'Sistema operativo y memoria',
        'LP' => 'Limpieza física',
        'LTYM' => 'Limpieza interna y mantenimiento',
        'LM' => 'Libre de malware',
        'O' => 'Otros',
    ];

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $filtros = $this->filtros($request);

        $query = Mantenimiento::with(['hardware', 'tecnico']);
        $this->aplicarFiltros($query, $q, $filtros);

        $mantenimientos = $query
            ->orderByDesc('mantenimiento_Id')
            ->paginate(15)
            ->withQueryString();

        return view('mantenimiento.index', [
            'mantenimientos' => $mantenimientos,
            'q' => $q,
            'filtros' => $filtros,
            'tecnicos' => Tecnico::orderBy('nombre')->get(),
            'ubicaciones' => Ubicacion::paraSeleccion(),
            'checks' => self::CHECKS,
        ]);
    }

    public function calendario(Request $request)
    {
        $filtros = $this->filtros($request);
        $mes = (string) $request->query('mes', now()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $mes)) {
            $mes = now()->format('Y-m');
        }

        $inicio = Carbon::createFromFormat('Y-m-d', $mes.'-01')->startOfMonth();
        $fin = $inicio->copy()->endOfMonth();

        $query = Mantenimiento::with(['hardware', 'tecnico']);
        $this->aplicarFiltros($query, '', $filtros);

        $items = $query->get()->filter(function (Mantenimiento $mantenimiento) use ($inicio, $fin) {
            $fecha = $mantenimiento->fechaCalendario();

            return $fecha && $fecha->betweenIncluded($inicio, $fin);
        });

        $porDia = $items->groupBy(fn (Mantenimiento $mantenimiento) => $mantenimiento->fechaCalendario()->format('Y-m-d'));

        $cursor = $inicio->copy()->startOfWeek(Carbon::MONDAY);
        $ultimo = $fin->copy()->endOfWeek(Carbon::SUNDAY);
        $semanas = [];
        while ($cursor->lte($ultimo)) {
            $semana = [];
            for ($i = 0; $i < 7; $i++) {
                $clave = $cursor->format('Y-m-d');
                $semana[] = [
                    'fecha' => $cursor->copy(),
                    'enMes' => $cursor->month === $inicio->month,
                    'items' => $porDia->get($clave, collect()),
                ];
                $cursor->addDay();
            }
            $semanas[] = $semana;
        }

        return view('mantenimiento.calendario', [
            'semanas' => $semanas,
            'inicio' => $inicio,
            'mes' => $mes,
            'anterior' => $inicio->copy()->subMonth()->format('Y-m'),
            'siguiente' => $inicio->copy()->addMonth()->format('Y-m'),
            'filtros' => $filtros,
            'tecnicos' => Tecnico::orderBy('nombre')->get(),
            'ubicaciones' => Ubicacion::paraSeleccion(),
        ]);
    }

    public function create(string $serial)
    {
        return view('mantenimiento.create', [
            'hardware' => Hardware::findOrFail($serial),
            'checks' => self::CHECKS,
            'tecnicos' => Tecnico::where('activo', true)->orderBy('nombre')->get(),
        ]);
    }

    public function store(Request $request, string $serial)
    {
        $hardware = Hardware::findOrFail($serial);

        $data = $this->validated($request, true);
        unset($data['fotos'], $data['tecnico_nuevo']);
        $data['Hw_Serial'] = $serial;
        $this->asignarTecnico($request, $data);
        $this->normalizarAlta($data);

        foreach (array_keys(self::CHECKS) as $k) {
            $data["mantenimiento_{$k}_C"] = $request->boolean("mantenimiento_{$k}_C");
        }

        $mantenimiento = Mantenimiento::create($data);
        $this->storeFotos($request, $mantenimiento);
        $this->bitacora($hardware, 'mantenimiento #'.$mantenimiento->mantenimiento_Id.' creado ('.$mantenimiento->estado.')');

        return redirect()
            ->route('hardware.show', $serial)
            ->with('ok', 'Mantenimiento registrado.');
    }

    public function show(string $id)
    {
        $mantenimiento = Mantenimiento::with(['hardware', 'fotos', 'tecnico'])->findOrFail($id);

        return view('mantenimiento.show', [
            'mantenimiento' => $mantenimiento,
            'checks' => self::CHECKS,
            'estados' => app(MantenimientoEstados::class),
            'mostrarDiagnostico' => $mantenimiento->diagnosticoVisiblePara(auth()->user()),
            'ofrecerSiguiente' => (int) session('ofrecer_siguiente') === (int) $mantenimiento->mantenimiento_Id,
        ]);
    }

    public function edit(string $id)
    {
        $mantenimiento = Mantenimiento::with('hardware')->findOrFail($id);
        if (! app(MantenimientoEstados::class)->puedeEditar($mantenimiento)) {
            return redirect()
                ->route('mant.show', $mantenimiento->mantenimiento_Id)
                ->with('error', 'Un mantenimiento completado o cancelado no se puede editar.');
        }

        return view('mantenimiento.edit', [
            'mantenimiento' => $mantenimiento,
            'hardware' => $mantenimiento->hardware,
            'checks' => self::CHECKS,
            'tecnicos' => Tecnico::where('activo', true)->orderBy('nombre')->get(),
        ]);
    }

    public function update(Request $request, string $id)
    {
        $mantenimiento = Mantenimiento::findOrFail($id);
        if (! app(MantenimientoEstados::class)->puedeEditar($mantenimiento)) {
            return redirect()
                ->route('mant.show', $mantenimiento->mantenimiento_Id)
                ->with('error', 'Un mantenimiento completado o cancelado no se puede editar.');
        }

        $data = $this->validated($request, false);
        unset($data['fotos'], $data['tecnico_nuevo'], $data['estado']);
        $this->asignarTecnico($request, $data);

        foreach (array_keys(self::CHECKS) as $k) {
            $data["mantenimiento_{$k}_C"] = $request->boolean("mantenimiento_{$k}_C");
        }

        if (($mantenimiento->estado === 'programado' || $mantenimiento->estado === 'en_proceso') && ! empty($data['fecha_programada'])) {
            $data['mantenimiento_fecha'] = $data['fecha_programada'];
        }

        $data['diagnostico_reservado'] = $request->boolean('diagnostico_reservado');
        $mantenimiento->update($data);
        $this->storeFotos($request, $mantenimiento);

        $hardware = Hardware::find($mantenimiento->Hw_Serial);
        if ($hardware) {
            $this->bitacora($hardware, 'mantenimiento #'.$mantenimiento->mantenimiento_Id.' editado');
        }

        return redirect()
            ->route('mant.show', $mantenimiento->mantenimiento_Id)
            ->with('ok', 'Mantenimiento actualizado.');
    }

    public function cambiarEstado(Request $request, string $id)
    {
        $mantenimiento = Mantenimiento::findOrFail($id);
        $siguiente = (string) $request->validate([
            'estado' => ['required', Rule::in(['en_proceso', 'completado', 'cancelado'])],
            'fecha_realizacion' => ['nullable', 'date'],
        ])['estado'];

        $actual = $mantenimiento->estado ?: 'completado';
        if (! app(MantenimientoEstados::class)->puedeTransicionar($actual, $siguiente)) {
            return back()->with('error', 'Ese cambio de estado no está permitido.');
        }

        $cambios = ['estado' => $siguiente];
        if ($siguiente === 'completado') {
            $fecha = $request->input('fecha_realizacion') ?: now()->toDateString();
            $cambios['fecha_realizacion'] = $fecha;
            $cambios['mantenimiento_fecha'] = $fecha;
        }

        $mantenimiento->update($cambios);

        $hardware = Hardware::find($mantenimiento->Hw_Serial);
        if ($hardware) {
            $accion = $siguiente === 'cancelado' ? 'cancelado' : 'estado '.$actual.'→'.$siguiente;
            $this->bitacora($hardware, 'mantenimiento #'.$mantenimiento->mantenimiento_Id.' '.$accion);
        }

        $redirect = redirect()
            ->route('mant.show', $mantenimiento->mantenimiento_Id)
            ->with('ok', 'Estado actualizado.');

        if ($siguiente === 'completado' && ($mantenimiento->tipo ?: 'preventivo') === 'preventivo') {
            $redirect->with('ofrecer_siguiente', $mantenimiento->mantenimiento_Id);
        }

        return $redirect;
    }

    public function programarSiguiente(Request $request, string $id)
    {
        $origen = Mantenimiento::findOrFail($id);
        if (($origen->estado ?: '') !== 'completado' || ($origen->tipo ?: 'preventivo') !== 'preventivo') {
            return back()->with('error', 'Solo un preventivo completado puede programar el siguiente.');
        }

        $dias = (int) $request->validate([
            'intervalo_dias' => ['required', 'integer', 'min:1', 'max:3650'],
        ])['intervalo_dias'];

        $base = $origen->fecha_realizacion ?? $origen->mantenimiento_fecha ?? now();
        $fecha = $base->copy()->addDays($dias)->toDateString();

        $siguiente = Mantenimiento::create([
            'Hw_Serial' => $origen->Hw_Serial,
            'tipo' => 'preventivo',
            'estado' => 'programado',
            'fecha_programada' => $fecha,
            'mantenimiento_fecha' => $fecha,
            'tecnico_id' => $origen->tecnico_id,
            'mantenimiento_Realiza' => $origen->mantenimiento_Realiza,
            'mantenimiento_Recibe' => $origen->mantenimiento_Recibe,
            'diagnostico_reservado' => false,
        ]);

        $hardware = Hardware::find($origen->Hw_Serial);
        if ($hardware) {
            $this->bitacora($hardware, 'mantenimiento #'.$siguiente->mantenimiento_Id.' programado desde #'.$origen->mantenimiento_Id);
        }

        return redirect()
            ->route('mant.show', $siguiente->mantenimiento_Id)
            ->with('ok', 'Siguiente mantenimiento programado.');
    }

    public function pdf(string $id)
    {
        $mantenimiento = Mantenimiento::with(['hardware.usuarioInv', 'hardware.modelo.marca', 'fotos', 'tecnico'])
            ->findOrFail($id);

        $pdf = Pdf::loadView('mantenimiento.pdf', [
            'mantenimiento' => $mantenimiento,
            'checks' => self::CHECKS,
            'mostrarDiagnostico' => $mantenimiento->diagnosticoVisiblePara(auth()->user()),
        ])->setPaper('a4');

        $filename = 'mantenimiento-'.$mantenimiento->mantenimiento_Id.'.pdf';

        return $pdf->download($filename);
    }

    public function destroy(string $id)
    {
        $mant = Mantenimiento::with('fotos')->findOrFail($id);
        if (! app(MantenimientoEstados::class)->puedeEliminar($mant)) {
            return back()->with('error', 'Solo se pueden eliminar mantenimientos programados o cancelados.');
        }

        $serial = $mant->Hw_Serial;
        $hardware = $serial ? Hardware::find($serial) : null;
        if ($hardware) {
            $this->bitacora($hardware, 'mantenimiento #'.$mant->mantenimiento_Id.' eliminado');
        }

        foreach ($mant->fotos as $foto) {
            $foto->delete();
        }

        $mant->delete();

        return redirect()
            ->route($serial ? 'hardware.show' : 'mant.index', $serial ?: [])
            ->with('ok', 'Mantenimiento eliminado.');
    }

    /**
     * @return array{tipo:string,estado:string,tecnico:string,ubicacion:string}
     */
    private function filtros(Request $request): array
    {
        return [
            'tipo' => trim((string) $request->query('tipo')),
            'estado' => trim((string) $request->query('estado')),
            'tecnico' => trim((string) $request->query('tecnico')),
            'ubicacion' => trim((string) $request->query('ubicacion')),
        ];
    }

    /**
     * @param  array{tipo:string,estado:string,tecnico:string,ubicacion:string}  $filtros
     */
    private function aplicarFiltros($query, string $q, array $filtros): void
    {
        $query->when($q !== '', function ($query) use ($q) {
            $query->where(function ($inner) use ($q) {
                $inner->whereTextLike('Hw_Serial', "%{$q}%")
                    ->orWhereTextLike('mantenimiento_Recibe', "%{$q}%")
                    ->orWhereTextLike('mantenimiento_Realiza', "%{$q}%");
            });
        });

        if (in_array($filtros['tipo'], ['preventivo', 'correctivo'], true)) {
            $query->where('tipo', $filtros['tipo']);
        }

        $hoy = now()->toDateString();
        if ($filtros['estado'] === 'vencido') {
            $query->where('estado', 'programado')->whereDate('fecha_programada', '<', $hoy);
        } elseif ($filtros['estado'] === 'programado') {
            $query->where('estado', 'programado')->where(function ($inner) use ($hoy) {
                $inner->whereNull('fecha_programada')->orWhereDate('fecha_programada', '>=', $hoy);
            });
        } elseif (in_array($filtros['estado'], ['en_proceso', 'completado', 'cancelado'], true)) {
            $query->where('estado', $filtros['estado']);
        }

        if ($filtros['tecnico'] !== '' && ctype_digit($filtros['tecnico'])) {
            $query->where('tecnico_id', (int) $filtros['tecnico']);
        }

        if ($filtros['ubicacion'] !== '' && ctype_digit($filtros['ubicacion'])) {
            $query->whereHas('hardware', fn ($hardware) => $hardware->where('UbicacionId', (int) $filtros['ubicacion']));
        }
    }

    private function validated(Request $request, bool $alta): array
    {
        $estado = (string) $request->input('estado', 'completado');

        return $request->validate([
            'mantenimiento_fecha' => [$alta && $estado !== 'programado' ? 'required' : 'nullable', 'date'],
            'fecha_programada' => [$estado === 'programado' ? 'required' : 'nullable', 'date'],
            'fecha_realizacion' => ['nullable', 'date'],
            'tipo' => ['nullable', Rule::in(['preventivo', 'correctivo'])],
            'estado' => ['nullable', Rule::in(['programado', 'completado'])],
            'tecnico_id' => ['nullable', 'integer'],
            'tecnico_nuevo' => ['nullable', 'string', 'max:80'],
            'diagnostico' => ['nullable', 'string', 'max:2000'],
            'actividades_realizadas' => ['nullable', 'string', 'max:2000'],
            'diagnostico_reservado' => ['nullable', 'boolean'],
            'mantenimiento_Realiza' => ['nullable', 'string', 'max:60'],
            'mantenimiento_Recibe' => ['nullable', 'string', 'max:60'],
            'mantenimiento_Observaciones' => ['nullable', 'string', 'max:300'],
            'mantenimiento_RFE_O' => ['nullable', 'string', 'max:300'],
            'mantenimiento_ST_O' => ['nullable', 'string', 'max:300'],
            'mantenimiento_STYM_O' => ['nullable', 'string', 'max:300'],
            'mantenimiento_LP_O' => ['nullable', 'string', 'max:300'],
            'mantenimiento_LTYM_O' => ['nullable', 'string', 'max:300'],
            'mantenimiento_LM_O' => ['nullable', 'string', 'max:300'],
            'mantenimiento_O_O' => ['nullable', 'string', 'max:300'],
            'fotos' => ['nullable', 'array', 'max:8'],
            'fotos.*' => ['image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function asignarTecnico(Request $request, array &$data): void
    {
        $nuevo = trim((string) $request->input('tecnico_nuevo'));
        if ($nuevo !== '') {
            $tecnico = Tecnico::query()->firstOrCreate(
                ['nombre' => $nuevo],
                ['activo' => true]
            );
            $data['tecnico_id'] = $tecnico->id;
            $data['mantenimiento_Realiza'] = $tecnico->nombre;

            return;
        }

        if (! empty($data['tecnico_id'])) {
            $tecnico = Tecnico::find($data['tecnico_id']);
            if ($tecnico) {
                $data['mantenimiento_Realiza'] = $tecnico->nombre;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function normalizarAlta(array &$data): void
    {
        $data['tipo'] = $data['tipo'] ?? 'preventivo';
        $data['estado'] = $data['estado'] ?? 'completado';
        $data['diagnostico_reservado'] = (bool) ($data['diagnostico_reservado'] ?? false);

        if ($data['estado'] === 'programado') {
            $data['mantenimiento_fecha'] = $data['fecha_programada'];
            $data['fecha_realizacion'] = null;

            return;
        }

        $data['estado'] = 'completado';
        $data['fecha_realizacion'] = $data['fecha_realizacion'] ?? $data['mantenimiento_fecha'];
        $data['fecha_programada'] = $data['fecha_programada'] ?? $data['mantenimiento_fecha'];
    }

    private function bitacora(Hardware $hardware, string $detalle): void
    {
        app(HardwareBitacora::class)->registrarEvento($hardware, $detalle, auth()->user());
    }

    private function storeFotos(Request $request, Mantenimiento $mantenimiento): void
    {
        if (! $request->hasFile('fotos')) {
            return;
        }

        $dir = 'mantenimientos/'.$mantenimiento->mantenimiento_Id;
        Storage::disk('public')->makeDirectory($dir);

        foreach ($request->file('fotos') as $file) {
            if (! $file->isValid()) {
                continue;
            }

            $safeName = uniqid().'_'.preg_replace('/[^a-zA-Z0-9._-]/', '_', $file->getClientOriginalName());
            $path = $file->storeAs($dir, $safeName, 'public');

            MantenimientoFoto::create([
                'mantenimiento_Id' => $mantenimiento->mantenimiento_Id,
                'archivo_path' => $path,
                'nombre_original' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType() ?: 'image/jpeg',
                'tamanio' => $file->getSize(),
                'created_at' => now(),
            ]);
        }
    }
}
