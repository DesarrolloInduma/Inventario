<?php

namespace App\Http\Controllers;

use App\Models\Hardware;
use App\Models\HardwareActa;
use App\Models\Dispositivo;
use App\Models\Software_Licenciado;
use App\Models\Software_NoLicenciado;
use App\Models\Leasing;
use App\Models\Modelo;
use App\Models\Monitor;
use App\Models\Propietario;
use App\Models\Procesador;
use App\Models\Proveedor;
use App\Models\Seguro;
use App\Models\Tipo;
use App\Models\Ubicacion;
use App\Models\UsuarioInv;
use App\Services\HardwareBitacora;
use App\Services\HardwareHistorial;
use App\Services\HardwareQr;
use App\Support\ActaUpload;
use App\Support\IndumaEmail;
use App\Support\SqlServer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class HardwareController extends Controller
{
    public function index(Request $request)
    {
        return $this->indexModulo($request, 'computadores');
    }

    public function impresoras(Request $request)
    {
        return $this->indexModulo($request, 'impresoras');
    }

    public function camaras(Request $request)
    {
        return $this->indexModulo($request, 'camaras');
    }

    private function indexModulo(Request $request, string $modulo)
    {
        $q = trim((string) $request->query('q'));

        $hardware = Hardware::with(['tipo', 'modelo', 'usuarioInv', 'ubicacion'])
            ->whereIn('TipoID', $this->tiposPorModulo($modulo)->pluck('TipoID'))
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->whereTextLike('Hw_Serial', "%{$q}%")
                        ->orWhereTextLike('Hw_Nombre', "%{$q}%")
                        ->orWhereHas('usuarioInv', function ($user) use ($q) {
                            $user->whereTextLike('UsuarioInvNombre', "%{$q}%")
                                ->orWhereTextLike('UsuarioInvArea', "%{$q}%")
                                ->orWhereTextLike('UsuarioInvCargo', "%{$q}%")
                                ->orWhereTextLike('UsuarioInvCorreo', "%{$q}%");
                        });
                });
            })
            ->orderBy('Hw_Serial')
            ->paginate(15)
            ->withQueryString();

        return view('hardware.index', compact('hardware', 'q', 'modulo'));
    }

    public function create()
    {
        return $this->createParaModulo('computadores');
    }

    public function createImpresora()
    {
        return $this->createParaModulo('impresoras');
    }

    public function createCamara()
    {
        return $this->createParaModulo('camaras');
    }

    private function createParaModulo(string $modulo)
    {
        return view('hardware.create', [
            'hardware' => new Hardware(),
            'modulo' => $modulo,
            'tipos' => $this->tiposPorModulo($modulo),
            'modelos' => Modelo::with('marca')->orderBy('Nombre')->get(),
            'procesadores' => Procesador::orderBy('Nombre')->get(),
            'monitores' => Monitor::with('proveedor')->orderBy('MonitorID')->get(),
            'usuarios' => UsuarioInv::orderBy('UsuarioInvNombre')->get(),
            'propietarios' => Propietario::orderBy('Nombre')->get(),
            'proveedores' => Proveedor::orderBy('Nombre')->get(),
            'leasings' => Leasing::orderBy('Entidad')->get(),
            'ubicaciones' => Ubicacion::paraSeleccion(),
            'seguros' => Seguro::orderBy('SeguroID')->get(),
            'dispositivos' => Dispositivo::orderBy('Dispositivos_Nombre')->get(),
            'softwareLicenciado' => Software_Licenciado::orderBy('Software_Nombre')->get(),
            'softwareNoLicenciado' => Software_NoLicenciado::orderBy('Softwarenl_Nombre')->get(),
        ]);
    }

    public function store(Request $request)
    {
        return $this->storeParaModulo($request, $this->moduloParaTipo((int) $request->input('TipoID')));
    }

    public function storeImpresora(Request $request)
    {
        return $this->storeParaModulo($request, 'impresoras');
    }

    public function storeCamara(Request $request)
    {
        return $this->storeParaModulo($request, 'camaras');
    }

    private function storeParaModulo(Request $request, string $modulo)
    {
        $this->validarTipoDelModulo($request, $modulo);
        $esSimple = $modulo !== 'computadores';
        if ($esSimple) {
            $this->olvidarDatosNoGenerales($request);
        } else {
            $request->merge(['ProcesadorID' => $this->saveManualProcessor($request)]);
            $request->merge(['UsuarioInvID' => $this->saveManualUser($request)]);
        }
        $data = $this->validated($request, null, $esSimple, $modulo);

        $hardware = Hardware::create($data);
        if (!$esSimple) {
            $hardware->dispositivos()->sync($request->input('dispositivos', []));
            $hardware->softwaresNoLicenciados()->sync($request->input('software_no_licenciado', []));
        }
        if (!$esSimple && $request->filled('observacion')) {
            $hardware->observaciones()->create([
                'Observacion_Detalle' => $request->input('observacion'),
                'Observacion_Fecha' => now()->toDateString(),
            ]);
        }
        if (!$esSimple) {
            foreach ($request->input('software_licenciado', []) as $softwareId) {
                $software = Software_Licenciado::find($softwareId);
                if ($software && ($software->Software_Cantidad === null || $software->hardwares()->count() < (int) $software->Software_Cantidad)) {
                    $hardware->softwaresLicenciados()->syncWithoutDetaching([$softwareId]);
                }
            }
        }

        $this->handleActaUpload($request, $hardware, 'acta_archivo', 'acta_titulo');

        app(HardwareBitacora::class)->registrarCambio(
            $hardware->fresh(['tipo', 'monitor', 'usuarioInv']),
            [],
            $hardware->only(array_keys($data)),
            $request->user(),
            'alta'
        );

        return redirect()
            ->route('hardware.show', $data['Hw_Serial'])
            ->with('ok', 'Equipo creado correctamente.');
    }

    public function show(string $serial)
    {
        $hardware = Hardware::with([
            'tipo', 'procesador', 'modelo.marca', 'monitor.proveedor', 'usuarioInv',
            'propietario', 'proveedor', 'leasing', 'ubicacion', 'seguro',
            'softwaresLicenciados', 'softwaresNoLicenciados',
            'dispositivos', 'mantenimientos', 'observaciones', 'actas',
            'cambiosDeUsuario',
        ])->findOrFail($serial);

        return view('hardware.show', [
            'hardware' => $hardware,
            'dispositivosDisponibles' => Dispositivo::orderBy('Dispositivos_Nombre')->get(),
        ]);
    }

    public function deliveryAct(Request $request, string $serial)
    {
        $hardware = Hardware::with([
            'tipo', 'modelo', 'procesador', 'monitor', 'usuarioInv',
            'ubicacion', 'dispositivos', 'softwaresLicenciados', 'softwaresNoLicenciados',
            'actas',
        ])->findOrFail($serial);

        $latestActa = $hardware->actas->first();
        if ($request->boolean('pdf') && $latestActa) {
            return $this->downloadActa($request, $serial, $latestActa->id);
        }

        return view('hardware.delivery-act', compact('hardware'));
    }

    public function edit(string $serial)
    {
        $hardware = Hardware::with('actas')->findOrFail($serial);
        $modulo = $this->moduloParaTipo((int) $hardware->TipoID);

        return view('hardware.edit', [
            'hardware' => $hardware,
            'modulo' => $modulo,
            'tipos' => $this->tiposPorModulo($modulo),
            'modelos' => Modelo::with('marca')->orderBy('Nombre')->get(),
            'procesadores' => Procesador::orderBy('Nombre')->get(),
            'monitores' => Monitor::with('proveedor')->orderBy('MonitorID')->get(),
            'usuarios' => UsuarioInv::orderBy('UsuarioInvNombre')->get(),
            'propietarios' => Propietario::orderBy('Nombre')->get(),
            'proveedores' => Proveedor::orderBy('Nombre')->get(),
            'leasings' => Leasing::orderBy('Entidad')->get(),
            'ubicaciones' => Ubicacion::paraSeleccion(),
            'seguros' => Seguro::orderBy('SeguroID')->get(),
            'dispositivos' => Dispositivo::orderBy('Dispositivos_Nombre')->get(),
            'softwareLicenciado' => Software_Licenciado::orderBy('Software_Nombre')->get(),
            'softwareNoLicenciado' => Software_NoLicenciado::orderBy('Softwarenl_Nombre')->get(),
        ]);
    }

    public function update(Request $request, string $serial)
    {
        $hardware = Hardware::findOrFail($serial);
        $esSimple = $this->esTipoSimple($request->input('TipoID'));
        if ($esSimple) {
            $this->olvidarDatosNoGenerales($request);
        } else {
            $request->merge(['ProcesadorID' => $this->saveManualProcessor($request)]);
            $request->merge(['UsuarioInvID' => $this->saveManualUser($request)]);
        }
        $data = $this->validated($request, $serial, $esSimple);

        unset($data['Hw_Serial']);
        $before = $hardware->only([
            'Hw_Nombre', 'UsuarioInvID', 'PropietarioID', 'ProveedorID', 'LeasingID', 'UbicacionId',
            'TipoID', 'ModeloID', 'Hw_FechaEntrega', 'Hw_FechaIngresoInventario', 'Hw_Estado', 'Activo', 'Revisado',
        ]);
        $hardware->update($data);
        $hardware->dispositivos()->sync($esSimple ? [] : $request->input('dispositivos', []));
        $hardware->softwaresNoLicenciados()->sync($esSimple ? [] : $request->input('software_no_licenciado', []));
        $hardware->softwaresLicenciados()->sync($esSimple ? [] : $request->input('software_licenciado', []));

        $this->handleActaUpload($request, $hardware, 'acta_archivo', 'acta_titulo');

        $fresh = $hardware->fresh(['tipo', 'monitor', 'usuarioInv', 'ubicacion']);
        $after = $fresh->only(array_keys($before));
        $motivo = $request->input('motivo_movimiento');
        $historialFields = app(HardwareHistorial::class)->registrarDesdeDiff(
            $fresh,
            $before,
            $after,
            $request->user(),
            is_string($motivo) ? $motivo : null
        );
        app(HardwareBitacora::class)->registrarCambio(
            $fresh,
            $before,
            $after,
            $request->user(),
            'actualización',
            $historialFields
        );

        return redirect()
            ->route('hardware.show', $serial)
            ->with('ok', 'Equipo actualizado correctamente.');
    }

    public function destroy(Request $request, string $serial)
    {
        if (! auth()->user()->esAdmin()) {
            abort(403, 'Solo un administrador puede dar de baja equipos.');
        }

        $data = $request->validate([
            'motivo' => ['nullable', 'string', 'max:300'],
        ]);

        $hardware = Hardware::findOrFail($serial);
        $before = ['Activo' => $hardware->Activo];
        $hardware->update(['Activo' => false]);
        $fresh = $hardware->fresh(['tipo', 'monitor', 'usuarioInv']);
        app(HardwareHistorial::class)->registrar(
            $fresh,
            HardwareHistorial::TIPO_BAJA,
            'Activo',
            'Inactivo',
            $request->user(),
            $data['motivo'] ?? null
        );
        app(HardwareBitacora::class)->registrarCambio(
            $fresh,
            $before,
            ['Activo' => false],
            $request->user(),
            'baja',
            ['Activo']
        );

        return redirect()
            ->route('hardware.index')
            ->with('ok', "Equipo {$serial} dado de baja.");
    }

    public function forceDestroy(Request $request, string $serial)
    {
        if (! auth()->user()->esAdmin()) {
            abort(403, 'Solo un administrador puede eliminar equipos de forma permanente.');
        }

        $data = $request->validate([
            'confirm_serial' => ['required', 'string', 'max:50'],
            'motivo' => ['nullable', 'string', 'max:300'],
        ]);

        $hardware = Hardware::with(['actas', 'mantenimientos.fotos'])->findOrFail($serial);

        if (! hash_equals(mb_strtoupper($hardware->Hw_Serial), mb_strtoupper(trim($data['confirm_serial'])))) {
            return back()
                ->withErrors(['confirm_serial' => 'Escriba el serial exacto del equipo para confirmar el borrado permanente.'])
                ->withInput();
        }

        DB::transaction(function () use ($hardware, $request, $data) {
            $this->eliminarHardwarePermanente(
                $hardware,
                $request->user(),
                trim((string) ($data['motivo'] ?? ''))
            );
        });

        return redirect()
            ->route('hardware.index')
            ->with('ok', "Equipo {$serial} eliminado permanentemente.");
    }

    public function forceDestroyBulk(Request $request)
    {
        if (! auth()->user()->esAdmin()) {
            abort(403, 'Solo un administrador puede eliminar equipos de forma permanente.');
        }

        $clave = (string) config('hardware.bulk_delete_password', '');
        if ($clave === '') {
            return back()->with('error', 'El borrado masivo está deshabilitado: falta configurar la contraseña especial.');
        }

        $data = $request->validate([
            'seriales' => ['required', 'array', 'min:1'],
            'seriales.*' => ['required', 'string', 'max:50'],
            'bulk_password' => ['required', 'string', 'max:200'],
            'motivo' => ['nullable', 'string', 'max:300'],
        ]);

        $entrada = $request->except('bulk_password');
        $limite = 'hardware-bulk-delete:'.$request->user()->getAuthIdentifier();
        $maxIntentos = (int) config('hardware.bulk_delete_max_attempts', 5);

        if (RateLimiter::tooManyAttempts($limite, $maxIntentos)) {
            $minutos = (int) ceil(RateLimiter::availableIn($limite) / 60);

            return back()
                ->withErrors(['bulk_password' => "Demasiados intentos fallidos. Intente de nuevo en {$minutos} minuto(s)."])
                ->withInput($entrada);
        }

        if (! hash_equals(hash('sha256', $clave), hash('sha256', $data['bulk_password']))) {
            RateLimiter::hit($limite, (int) config('hardware.bulk_delete_lock_minutes', 15) * 60);
            Log::warning('Contraseña incorrecta en borrado masivo de equipos.', [
                'usuario' => $request->user()->email,
                'ip' => $request->ip(),
            ]);

            return back()
                ->withErrors(['bulk_password' => 'La contraseña especial es incorrecta.'])
                ->withInput($entrada);
        }

        RateLimiter::clear($limite);

        $seriales = collect($data['seriales'])
            ->map(fn ($s) => trim((string) $s))
            ->filter()
            ->unique()
            ->values();

        $equipos = Hardware::with(['actas', 'mantenimientos.fotos'])
            ->whereIn('Hw_Serial', $seriales)
            ->get();

        if ($equipos->isEmpty()) {
            return back()->with('error', 'No se encontraron los equipos seleccionados.');
        }

        $motivo = trim((string) ($data['motivo'] ?? ''));
        $borrados = 0;

        DB::transaction(function () use ($equipos, $request, $motivo, &$borrados) {
            foreach ($equipos as $hardware) {
                $this->eliminarHardwarePermanente($hardware, $request->user(), $motivo);
                $borrados++;
            }
        });

        // La página actual puede quedar vacía tras el borrado; se vuelve a la primera.
        $destino = url()->previous();
        $query = [];
        parse_str((string) parse_url($destino, PHP_URL_QUERY), $query);
        unset($query['page']);
        $destino = strtok($destino, '?').($query !== [] ? '?'.http_build_query($query) : '');

        return redirect($destino)->with('ok', "{$borrados} equipo(s) eliminado(s) permanentemente.");
    }

    private function eliminarHardwarePermanente(Hardware $hardware, $actor, string $motivo = ''): void
    {
        $hardware->loadMissing(['actas', 'mantenimientos.fotos']);

        $detalle = 'eliminación permanente de '.$hardware->Hw_Serial
            .($motivo !== '' ? ': '.$motivo : '');

        app(HardwareBitacora::class)->registrarEvento($hardware, $detalle, $actor);

        foreach ($hardware->actas as $acta) {
            $filePath = storage_path("app/public/{$acta->archivo_path}");
            if (is_file($filePath)) {
                @unlink($filePath);
            }
            $legacyPath = storage_path("app/{$acta->archivo_path}");
            if (is_file($legacyPath)) {
                @unlink($legacyPath);
            }
        }

        foreach ($hardware->mantenimientos as $mantenimiento) {
            foreach ($mantenimiento->fotos ?? [] as $foto) {
                $foto->delete();
            }
            $mantenimiento->delete();
        }

        if (Schema::hasTable('alerta_notificaciones')) {
            DB::table('alerta_notificaciones')
                ->where('activo_serial', $hardware->Hw_Serial)
                ->delete();
        }

        $hardware->delete();
    }

    public function restore(Request $request, string $serial)
    {
        if (! auth()->user()->esAdmin()) {
            abort(403, 'Solo un administrador puede reactivar equipos.');
        }

        $hardware = Hardware::findOrFail($serial);
        $before = ['Activo' => $hardware->Activo];
        $hardware->update(['Activo' => true]);
        $fresh = $hardware->fresh(['tipo', 'monitor', 'usuarioInv']);
        app(HardwareHistorial::class)->registrar(
            $fresh,
            HardwareHistorial::TIPO_REACTIVACION,
            'Inactivo',
            'Activo',
            $request->user(),
            $request->input('motivo')
        );
        app(HardwareBitacora::class)->registrarCambio(
            $fresh,
            $before,
            ['Activo' => true],
            $request->user(),
            'reactivación',
            ['Activo']
        );

        return redirect()
            ->route('hardware.show', $serial)
            ->with('ok', "Equipo {$serial} reactivado.");
    }

    public function storeObservation(Request $request, string $serial)
    {
        $hardware = Hardware::findOrFail($serial);
        $data = $request->validate([
            'Observacion_Detalle' => ['required', 'string', 'max:300'],
        ]);

        $hardware->observaciones()->create([
            'Observacion_Detalle' => $data['Observacion_Detalle'],
            'Observacion_Fecha' => now()->toDateString(),
        ]);

        return back()->with('ok', 'Observación registrada.');
    }

    public function destroyObservation(string $serial, int $id)
    {
        Hardware::findOrFail($serial)->observaciones()
            ->whereKey($id)
            ->firstOrFail()
            ->delete();

        return back()->with('ok', 'Observación eliminada.');
    }

    public function syncDevices(Request $request, string $serial)
    {
        $hardware = Hardware::findOrFail($serial);
        $data = $request->validate([
            'dispositivos' => ['nullable', 'array'],
            'dispositivos.*' => ['integer', 'exists:Dispositivo,Dispositivo_Codigo'],
            'validaciones' => ['nullable', 'array'],
            'validaciones.*' => ['integer', 'exists:Dispositivo,Dispositivo_Codigo'],
        ]);

        $seleccionados = collect($data['dispositivos'] ?? [])->map(fn ($id) => (int) $id)->all();
        $validados = collect($data['validaciones'] ?? [])->map(fn ($id) => (int) $id)->all();

        $sync = [];
        foreach ($seleccionados as $codigo) {
            // Validación = periférico verificado físicamente en entrega/inventario.
            $sync[$codigo] = ['Validacion' => in_array($codigo, $validados, true)];
        }

        $hardware->dispositivos()->sync($sync);

        return back()->with('ok', 'Dispositivos actualizados.');
    }

    public function storeUserChange(Request $request, string $serial)
    {
        $hardware = Hardware::findOrFail($serial);
        $data = $request->validate([
            'UsuarioActual' => ['required', 'string', 'max:30'],
            'FechaCambio' => ['required', 'date'],
            'Motivo' => ['nullable', 'string', 'max:300'],
        ]);

        $usuarioNombre = trim($data['UsuarioActual']);
        $usuario = UsuarioInv::query()
            ->whereRaw(SqlServer::lowerEquals('UsuarioInvNombre'), [$usuarioNombre])
            ->first();

        if (! $usuario) {
            $usuarioId = strtoupper(Str::slug($usuarioNombre, '')) ?: 'USR-'.Str::random(4);
            $usuario = UsuarioInv::create([
                'UsuarioInvID' => $usuarioId,
                'UsuarioInvNombre' => $usuarioNombre,
                'UsuarioInvArea' => 'Sin asignar',
                'UsuarioInvCorreo' => Str::lower($usuarioId).'@induma.com.co',
            ]);
        }

        $anterior = $hardware->usuarioInv?->UsuarioInvNombre ?? 'Sin asignar';
        $hardware->update(['UsuarioInvID' => $usuario->UsuarioInvID]);
        app(HardwareHistorial::class)->registrar(
            $hardware->fresh(['usuarioInv']),
            HardwareHistorial::TIPO_USUARIO,
            $anterior,
            $usuarioNombre,
            $request->user(),
            $data['Motivo'] ?? null,
            new \DateTimeImmutable($data['FechaCambio'])
        );

        return back()->with('ok', 'Cambio de usuario registrado.');
    }

    /** Ficha pública-segura (sin fechas admin); usada por el QR. */
    public function ficha(string $serial)
    {
        $hardware = Hardware::with([
            'tipo', 'modelo.marca', 'usuarioInv', 'ubicacion', 'propietario',
        ])->findOrFail($serial);

        return view('hardware.ficha', [
            'hardware' => $hardware,
            'mostrarFechasAdmin' => false,
        ]);
    }

    /** Etiqueta imprimible con QR estable hacia la ficha. */
    public function etiqueta(string $serial, HardwareQr $qr)
    {
        $hardware = Hardware::with(['tipo', 'modelo.marca'])->findOrFail($serial);

        return view('hardware.etiqueta', [
            'labels' => collect([$this->etiquetaDe($hardware, $qr)]),
            'volver' => route('hardware.show', $hardware->Hw_Serial),
        ]);
    }

    /** Varias etiquetas pequeñas en una sola hoja. */
    public function etiquetas(Request $request, HardwareQr $qr)
    {
        $seriales = collect($request->input('seriales', []))
            ->filter(fn ($serial) => is_string($serial) && trim($serial) !== '')
            ->map(fn ($serial) => trim($serial))
            ->unique()
            ->take(60)
            ->values();

        if ($seriales->isEmpty()) {
            return redirect()->route('hardware.index')->with('error', 'Seleccione al menos un equipo para imprimir etiquetas.');
        }

        $porSerial = Hardware::with(['tipo', 'modelo.marca'])
            ->whereIn('Hw_Serial', $seriales)
            ->get()
            ->keyBy('Hw_Serial');

        $labels = $seriales
            ->map(fn (string $serial) => $porSerial->get($serial))
            ->filter()
            ->map(fn (Hardware $hardware) => $this->etiquetaDe($hardware, $qr))
            ->values();

        if ($labels->isEmpty()) {
            return redirect()->route('hardware.index')->with('error', 'No se encontraron los equipos seleccionados.');
        }

        return view('hardware.etiqueta', [
            'labels' => $labels,
            'volver' => url()->previous(),
        ]);
    }

    /**
     * @return array{serial:string,nombre:string,meta:string,qrSvg:string}
     */
    private function etiquetaDe(Hardware $hardware, HardwareQr $qr): array
    {
        $modelo = trim(($hardware->modelo?->marca?->Nombre ?? '').' '.($hardware->modelo?->Nombre ?? ''));

        return [
            'serial' => (string) $hardware->Hw_Serial,
            'nombre' => (string) ($hardware->Hw_Nombre ?: $hardware->Hw_Serial),
            'meta' => trim(($hardware->tipo->Nombre ?? 'Equipo').($modelo !== '' ? ' · '.$modelo : '')),
            'qrSvg' => $qr->svgDataUri($qr->fichaUrl($hardware)),
        ];
    }

    public function storeActa(Request $request, string $serial)
    {
        $hardware = Hardware::findOrFail($serial);

        $request->validate([
            'archivo' => ActaUpload::rules(true),
            'titulo' => ['nullable', 'string', 'max:150'],
        ], ActaUpload::messages('archivo'));

        $this->persistActaFile($request->file('archivo'), $hardware, $request->input('titulo'));

        return back()->with('ok', 'Acta o documento adjuntado correctamente.');
    }

    public function downloadActa(Request $request, string $serial, int $id)
    {
        $hardware = Hardware::findOrFail($serial);
        $acta = $hardware->actas()->findOrFail($id);

        $filePath = storage_path("app/public/{$acta->archivo_path}");
        if (!file_exists($filePath)) {
            $filePath = storage_path("app/{$acta->archivo_path}");
        }

        if (!file_exists($filePath)) {
            abort(404, 'El archivo solicitado no se encuentra en el servidor.');
        }

        if ($request->boolean('inline') && in_array($acta->mime_type, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])) {
            return response()->file($filePath, [
                'Content-Type' => $acta->mime_type ?: 'application/octet-stream',
                'Content-Disposition' => 'inline; filename="' . $acta->nombre_original . '"',
            ]);
        }

        return response()->download($filePath, $acta->nombre_original, [
            'Content-Type' => $acta->mime_type ?: 'application/octet-stream',
        ]);
    }

    public function destroyActa(string $serial, int $id)
    {
        $hardware = Hardware::findOrFail($serial);
        $acta = $hardware->actas()->findOrFail($id);

        $filePath = storage_path("app/public/{$acta->archivo_path}");
        if (file_exists($filePath)) {
            @unlink($filePath);
        }
        $legacyPath = storage_path("app/{$acta->archivo_path}");
        if (file_exists($legacyPath)) {
            @unlink($legacyPath);
        }

        $acta->delete();

        return back()->with('ok', 'Acta eliminada correctamente.');
    }

    private function tiposPorModulo(string $modulo)
    {
        return Tipo::query()->orderBy('Nombre')->get()->filter(function (Tipo $tipo) use ($modulo) {
            $nombre = Str::ascii(mb_strtolower(trim($tipo->Nombre)));
            $esImpresora = str_contains($nombre, 'impresor');
            $esCamara = str_contains($nombre, 'camara') || str_contains($nombre, 'camera');

            return match ($modulo) {
                'impresoras' => $esImpresora,
                'camaras' => $esCamara,
                default => !$esImpresora && !$esCamara,
            };
        })->values();
    }

    private function moduloParaTipo(?int $tipoId): string
    {
        if ($this->tipoPerteneceAlModulo($tipoId, 'impresoras')) {
            return 'impresoras';
        }
        if ($this->tipoPerteneceAlModulo($tipoId, 'camaras')) {
            return 'camaras';
        }

        return 'computadores';
    }

    private function tipoPerteneceAlModulo(?int $tipoId, string $modulo): bool
    {
        return $tipoId !== null && $this->tiposPorModulo($modulo)
            ->contains(fn (Tipo $tipo) => (int) $tipo->TipoID === $tipoId);
    }

    private function esTipoSimple(?int $tipoId): bool
    {
        return $this->tipoPerteneceAlModulo($tipoId, 'impresoras')
            || $this->tipoPerteneceAlModulo($tipoId, 'camaras');
    }

    private function validarTipoDelModulo(Request $request, string $modulo): void
    {
        $request->validate([
            'TipoID' => ['required', 'integer', Rule::in($this->tiposPorModulo($modulo)->pluck('TipoID')->all())],
        ]);
    }

    private function olvidarDatosNoGenerales(Request $request): void
    {
        $request->replace($request->except([
            'usuario_id',
            'usuario_nombre',
            'usuario_cargo',
            'usuario_area',
            'usuario_correo',
            'UsuarioInvID',
            'procesador_nombre',
            'procesador_velocidad',
            'ProcesadorID',
            'Hw_Ram',
            'Hw_Disco_Duro',
            'Hw_Estado',
            'MacEthernet',
            'MacWireless',
            'MonitorID',
            'dispositivos',
            'observacion',
            'observacion_fecha',
            'software_licenciado',
            'software_no_licenciado',
        ]));
    }

    private function validated(Request $request, ?string $ignoreSerial = null, bool $esSimple = false, ?string $modulo = null): array
    {
        if ($modulo !== null) {
            $this->validarTipoDelModulo($request, $modulo);
        }

        $serialUnique = SqlServer::uniqueRule('Hardware', 'Hw_Serial', $ignoreSerial, 'Hw_Serial');

        $data = $request->validate([
            'Hw_Serial' => ['required', 'string', 'max:50', $serialUnique],
            'Hw_Serial_Cargador' => ['nullable', 'string', 'max:50'],
            'Hw_Nombre' => ['required', 'string', 'max:50'],
            'ProcesadorID' => $esSimple
                ? ['nullable', 'integer', 'exists:Procesador,ProcesadorID']
                : ['required', 'integer', 'exists:Procesador,ProcesadorID'],
            'Hw_Ram' => ['nullable', 'string', 'max:50'],
            'Hw_Disco_Duro' => ['nullable', 'string', 'max:50'],
            'Hw_FechaCompra' => ['nullable', 'date'],
            'Hw_FechaEntrega' => ['nullable', 'date'],
            'Hw_FechaIngresoInventario' => ['nullable', 'date'],
            'TipoID' => ['required', 'integer', 'exists:Tipo,TipoID'],
            'ModeloID' => ['required', 'integer', 'exists:Modelo,ModeloID'],
            'MonitorID' => ['nullable', 'string', 'exists:Monitor,MonitorID'],
            'UsuarioInvID' => $esSimple
                ? ['nullable', 'string', 'exists:UsuarioInv,UsuarioInvID']
                : ['required', 'string', 'exists:UsuarioInv,UsuarioInvID'],
            'PropietarioID' => ['required', 'integer', 'exists:Propietario,PropietarioID'],
            'ProveedorID' => ['required', 'string', 'exists:Proveedor,ProveedorID'],
            'LeasingID' => ['required', 'integer', 'exists:Leasing,LeasingID'],
            'UbicacionId' => ['required', 'integer', 'exists:Ubicacion,UbicacionId'],
            'SeguroID' => ['nullable', 'integer', 'exists:Seguro,SeguroID'],
            'Revisado' => ['nullable', 'boolean'],
            'Activo' => ['nullable', 'boolean'],
            'Hw_FechaRenovacion' => ['nullable', 'date'],
            'Hw_FechaFinGarantia' => ['nullable', 'date'],
            'Hw_Estado' => ['nullable', 'string', 'max:50'],
            'MacEthernet' => ['nullable', 'string', 'max:50', SqlServer::uniqueRule('Hardware', 'MacEthernet', $ignoreSerial, 'Hw_Serial')],
            'MacWireless' => ['nullable', 'string', 'max:50', SqlServer::uniqueRule('Hardware', 'MacWireless', $ignoreSerial, 'Hw_Serial')],
            'acta_archivo' => ActaUpload::rules(false),
            'acta_titulo' => ['nullable', 'string', 'max:150'],
        ], array_merge(ActaUpload::messages('acta_archivo'), [
            'PropietarioID.required' => 'Seleccione un propietario.',
            'ProveedorID.required' => 'Seleccione un proveedor.',
            'LeasingID.required' => 'Seleccione un contrato de leasing.',
            'UbicacionId.required' => 'Seleccione una ubicación.',
        ]));

        foreach (['Revisado', 'Activo'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }

        if ($esSimple) {
            $data['ProcesadorID'] = null;
            $data['UsuarioInvID'] = null;
            $data['MonitorID'] = null;
            $data['Hw_Ram'] = null;
            $data['Hw_Disco_Duro'] = null;
            $data['Hw_Estado'] = null;
            $data['MacEthernet'] = null;
            $data['MacWireless'] = null;
        }

        // No auto-asignar catálogos: deben venir del formulario.
        unset($data['acta_archivo'], $data['acta_titulo']);

        return $data;
    }

    private function saveManualUser(Request $request): string
    {
        $user = $request->validate([
            'usuario_id' => ['required', 'string', 'max:30'],
            'usuario_nombre' => ['required', 'string', 'max:50'],
            'usuario_cargo' => ['nullable', 'string', 'max:50'],
            'usuario_area' => ['required', 'string', 'max:50'],
            'usuario_correo' => array_merge(
                IndumaEmail::rules(true),
                [SqlServer::uniqueRule('UsuarioInv', 'UsuarioInvCorreo', $request->input('usuario_id'), 'UsuarioInvID')]
            ),
        ], [
            'usuario_correo.ends_with' => IndumaEmail::message(),
        ]);

        UsuarioInv::updateOrCreate(
            ['UsuarioInvID' => $user['usuario_id']],
            [
                'UsuarioInvNombre' => $user['usuario_nombre'],
                'UsuarioInvCargo' => $user['usuario_cargo'] ?? null,
                'UsuarioInvArea' => $user['usuario_area'],
                'UsuarioInvCorreo' => $user['usuario_correo'],
            ]
        );

        return $user['usuario_id'];
    }

    private function saveManualProcessor(Request $request): int
    {
        $processor = $request->validate([
            'procesador_nombre' => ['required', 'string', 'max:50'],
            'procesador_velocidad' => ['nullable', 'string', 'max:10'],
        ]);

        return Procesador::firstOrCreate([
            'Nombre' => $processor['procesador_nombre'],
            'Velocidad' => $processor['procesador_velocidad'] ?? null,
        ])->ProcesadorID;
    }

    private function handleActaUpload(Request $request, Hardware $hardware, string $fileInput = 'acta_archivo', string $titleInput = 'acta_titulo'): ?HardwareActa
    {
        if (! $request->hasFile($fileInput)) {
            return null;
        }

        // Ya validado en validated()/storeActa; revalidar por seguridad en create/update.
        $request->validate([
            $fileInput => ActaUpload::rules(true),
            $titleInput => ['nullable', 'string', 'max:150'],
        ], ActaUpload::messages($fileInput));

        return $this->persistActaFile($request->file($fileInput), $hardware, $request->input($titleInput));
    }

    private function persistActaFile(\Illuminate\Http\UploadedFile $file, Hardware $hardware, ?string $titulo = null): HardwareActa
    {
        $originalName = $file->getClientOriginalName();
        $mime = $file->getClientMimeType() ?: 'application/octet-stream';
        $size = $file->getSize();
        $filename = uniqid().'_'.preg_replace('/[^a-zA-Z0-9._-]/', '_', $originalName);
        $relativeDir = "actas/{$hardware->Hw_Serial}";

        $path = $file->storeAs($relativeDir, $filename, 'public');
        if ($path === false) {
            throw new \RuntimeException("No se pudo guardar el archivo de acta en {$relativeDir}.");
        }

        return $hardware->actas()->create([
            'nombre_original' => $originalName,
            'archivo_path' => $path,
            'titulo' => ($titulo !== null && trim($titulo) !== '')
                ? $titulo
                : pathinfo($originalName, PATHINFO_FILENAME),
            'mime_type' => $mime,
            'tamanio' => $size,
        ]);
    }
}
