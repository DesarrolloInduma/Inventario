<?php

namespace App\Http\Controllers;

use App\Models\Hardware;
use App\Models\Auditoria;
use App\Models\Software_Licenciado;
use App\Models\Ubicacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteController extends Controller
{
    public function index()
    {
        return view('reportes.index');
    }

    public function hardware(Request $request)
    {
        [$hardware, $q, $activo, $ubicacionId] = $this->filteredHardware($request);
        $ubicaciones = Ubicacion::orderBy('UbicacionNombre')->get();

        return view('reportes.hardware', compact('hardware', 'q', 'activo', 'ubicacionId', 'ubicaciones'));
    }

    public function software()
    {
        $software = Software_Licenciado::withCount('hardwares')->orderBy('Software_Nombre')->get();

        return view('reportes.software', compact('software'));
    }

    public function auditoria(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $auditorias = Auditoria::query()
            ->when($q !== '', fn ($query) => $query->whereTextLike('Hw_Serial', "%{$q}%"))
            ->orderByDesc('FechaAuditoria')->get();

        return view('reportes.auditoria', compact('auditorias', 'q'));
    }

    public function hardwareCsv(Request $request): StreamedResponse
    {
        [$hardware] = $this->filteredHardware($request);

        return response()->streamDownload(function () use ($hardware) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Serial', 'Equipo', 'Tipo', 'Marca', 'Modelo', 'Usuario', 'Ubicacion', 'Activo']);
            foreach ($hardware as $equipo) {
                fputcsv($handle, [
                    $equipo->Hw_Serial,
                    $equipo->Hw_Nombre,
                    $equipo->tipo->Nombre ?? '',
                    $equipo->modelo->marca->Nombre ?? '',
                    $equipo->modelo->Nombre ?? '',
                    $equipo->usuarioInv->UsuarioInvNombre ?? '',
                    $equipo->ubicacion->UbicacionNombre ?? '',
                    $equipo->Activo ? 'Si' : 'No',
                ]);
            }
            fclose($handle);
        }, 'reporte-hardware.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: \Illuminate\Support\Collection, 1: string, 2: string, 3: string}
     */
    private function filteredHardware(Request $request): array
    {
        $q = trim((string) $request->query('q'));
        $activo = (string) $request->query('activo', '');
        $ubicacionId = (string) $request->query('ubicacion', '');

        $hardware = Hardware::with(['tipo', 'modelo.marca', 'usuarioInv', 'ubicacion'])
            ->when($q !== '', function (Builder $query) use ($q) {
                $query->where(function (Builder $inner) use ($q) {
                    $inner->whereTextLike('Hw_Serial', "%{$q}%")
                        ->orWhereTextLike('Hw_Nombre', "%{$q}%");
                });
            })
            ->when($activo === '1', fn (Builder $query) => $query->where('Activo', true))
            ->when($activo === '0', fn (Builder $query) => $query->where('Activo', false))
            ->when($ubicacionId !== '', fn (Builder $query) => $query->where('UbicacionId', $ubicacionId))
            ->orderBy('Hw_Serial')
            ->get();

        return [$hardware, $q, $activo, $ubicacionId];
    }
}
