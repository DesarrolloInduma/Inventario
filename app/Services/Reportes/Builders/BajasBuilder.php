<?php

namespace App\Services\Reportes\Builders;

use App\Models\Cambio_de_Usuario;
use App\Models\Hardware;
use App\Models\Ubicacion;
use App\Models\User;
use App\Services\HardwareHistorial;
use App\Services\Reportes\ReportFilterValidator;
use App\Services\Reportes\ReportResult;

class BajasBuilder
{
    public function __construct(private readonly ReportFilterValidator $filters) {}

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function build(array $filtros, User $user): ReportResult
    {
        abort_unless($user->esAdmin(), 403);

        $limit = (int) config('reportes.max_rows', 3000);
        $headers = ['Fecha baja', 'Serial', 'Equipo', 'Ubicación', 'Motivo', 'Registrado por'];

        $query = Cambio_de_Usuario::query()
            ->select([
                'Id', 'FechaCambio', 'Hard_Srl', 'TipoMovimiento',
                'Motivo', 'RegistradoPor', 'ValorNuevo',
            ])
            ->where('TipoMovimiento', HardwareHistorial::TIPO_BAJA);

        if (! empty($filtros['desde'])) {
            $query->whereDate('FechaCambio', '>=', $filtros['desde']);
        }
        if (! empty($filtros['hasta'])) {
            $query->whereDate('FechaCambio', '<=', $filtros['hasta']);
        }

        $movimientos = $query->orderByDesc('Id')->get();
        if (! empty($filtros['sede']) || ! empty($filtros['ubicacion'])) {
            $seriales = Hardware::query()
                ->select(['Hw_Serial', 'UbicacionId'])
                ->when(! empty($filtros['ubicacion']), fn ($q) => $q->where('UbicacionId', $filtros['ubicacion']))
                ->when(! empty($filtros['sede']), function ($q) use ($filtros) {
                    $ids = Ubicacion::query()->where('UbicacionNombre', $filtros['sede'])->pluck('UbicacionId');
                    $q->whereIn('UbicacionId', $ids);
                })
                ->pluck('Hw_Serial');
            $movimientos = $movimientos->whereIn('Hard_Srl', $seriales)->values();
        }

        $total = $movimientos->count();
        $serials = $movimientos->take($limit)->pluck('Hard_Srl')->unique()->filter()->all();
        $equipos = Hardware::query()
            ->select(['Hw_Serial', 'Hw_Nombre', 'UbicacionId'])
            ->with('ubicacion:UbicacionId,UbicacionNombre')
            ->whereIn('Hw_Serial', $serials ?: ['__none__'])
            ->get()
            ->keyBy('Hw_Serial');

        $rows = [];
        foreach ($movimientos->take($limit) as $m) {
            $hw = $equipos->get($m->Hard_Srl);
            $rows[] = [
                optional($m->FechaCambio)->format('d/m/Y') ?? '',
                (string) ($m->Hard_Srl ?? ''),
                (string) ($hw->Hw_Nombre ?? ''),
                (string) ($hw->ubicacion->UbicacionNombre ?? ''),
                (string) ($m->Motivo ?? ''),
                (string) ($m->RegistradoPor ?? ''),
            ];
        }

        return new ReportResult(
            key: 'bajas',
            titulo: 'Bajas',
            headers: $headers,
            rows: $rows,
            summary: ['Total' => $total, 'En PDF' => count($rows)],
            appliedFilters: $this->filters->etiquetas($filtros),
            paper: 'portrait',
            truncated: $total > $limit,
            totalMatched: $total,
            rowLimit: $limit,
        );
    }
}
