<?php

namespace App\Services\Reportes\Builders;

use App\Models\Hardware;
use App\Models\Ubicacion;
use App\Models\User;
use App\Services\Reportes\ReportFilterValidator;
use App\Services\Reportes\ReportResult;
use Carbon\Carbon;

class GarantiasBuilder
{
    public function __construct(private readonly ReportFilterValidator $filters) {}

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function build(array $filtros, User $user): ReportResult
    {
        $limit = (int) config('reportes.max_rows', 3000);
        $hoy = now('America/Bogota')->startOfDay();
        $warn = (int) config('alerts.warn_days', 30);

        // Lista explícita: incluye fin de garantía (visible en ficha); sin fechas de ingreso/entrega.
        $headers = ['Serial', 'Equipo', 'Usuario', 'Ubicación', 'Fin de garantía', 'Estado garantía'];

        $query = Hardware::query()
            ->select(['Hw_Serial', 'Hw_Nombre', 'UsuarioInvID', 'UbicacionId', 'Hw_FechaFinGarantia', 'Activo'])
            ->with([
                'usuarioInv:UsuarioInvID,UsuarioInvNombre',
                'ubicacion:UbicacionId,UbicacionNombre',
            ])
            ->whereNotNull('Hw_FechaFinGarantia');

        if (! empty($filtros['sede'])) {
            $ids = Ubicacion::query()->where('UbicacionNombre', $filtros['sede'])->pluck('UbicacionId');
            $query->whereIn('UbicacionId', $ids);
        }
        if (! empty($filtros['ubicacion'])) {
            $query->where('UbicacionId', $filtros['ubicacion']);
        }
        if (! empty($filtros['desde'])) {
            $query->whereDate('Hw_FechaFinGarantia', '>=', $filtros['desde']);
        }
        if (! empty($filtros['hasta'])) {
            $query->whereDate('Hw_FechaFinGarantia', '<=', $filtros['hasta']);
        }

        $items = $query->orderBy('Hw_FechaFinGarantia')->get();
        $items = $items->map(function (Hardware $hw) use ($hoy, $warn) {
            $fin = Carbon::parse($hw->Hw_FechaFinGarantia->toDateString(), 'America/Bogota')->startOfDay();
            $estado = match (true) {
                $fin->lt($hoy) => 'garantia_vencida',
                $fin->lte($hoy->copy()->addDays($warn)) => 'garantia_por_vencer',
                default => 'garantia_vigente',
            };

            return [$hw, $estado, $fin];
        });

        $filtroEstado = $filtros['estado'] ?? null;
        if (is_string($filtroEstado) && str_starts_with($filtroEstado, 'garantia_')) {
            $items = $items->filter(fn ($t) => $t[1] === $filtroEstado)->values();
        }

        $total = $items->count();
        $rows = [];
        foreach ($items->take($limit) as [$hw, $estado, $fin]) {
            $rows[] = [
                (string) $hw->Hw_Serial,
                (string) ($hw->Hw_Nombre ?? ''),
                (string) ($hw->usuarioInv->UsuarioInvNombre ?? ''),
                (string) ($hw->ubicacion->UbicacionNombre ?? ''),
                $fin->format('d/m/Y'),
                match ($estado) {
                    'garantia_vencida' => 'Vencida',
                    'garantia_por_vencer' => 'Por vencer',
                    default => 'Vigente',
                },
            ];
        }

        return new ReportResult(
            key: 'garantias',
            titulo: 'Garantías',
            headers: $headers,
            rows: $rows,
            summary: [
                'Total' => $total,
                'En PDF' => count($rows),
            ],
            appliedFilters: $this->filters->etiquetas($filtros),
            paper: 'portrait',
            truncated: $total > $limit,
            totalMatched: $total,
            rowLimit: $limit,
        );
    }
}
