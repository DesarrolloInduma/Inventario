<?php

namespace App\Services\Reportes\Builders;

use App\Models\Mantenimiento;
use App\Models\Ubicacion;
use App\Models\User;
use App\Services\Reportes\ReportFilterValidator;
use App\Services\Reportes\ReportResult;
use Illuminate\Database\Eloquent\Builder;

class MantenimientosBuilder
{
    public function __construct(private readonly ReportFilterValidator $filters) {}

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function build(array $filtros, User $user): ReportResult
    {
        $admin = (bool) $user->esAdmin();
        $limit = (int) config('reportes.max_rows', 3000);

        $headers = $admin
            ? ['ID', 'Serial', 'Equipo', 'Tipo', 'Estado', 'F. programada', 'F. realización', 'Técnico', 'Diagnóstico']
            : ['ID', 'Serial', 'Equipo', 'Tipo', 'Estado', 'F. programada', 'F. realización', 'Técnico'];

        $select = [
            'mantenimiento_Id', 'Hw_Serial', 'tipo', 'estado',
            'fecha_programada', 'fecha_realizacion', 'mantenimiento_fecha',
            'mantenimiento_Realiza', 'tecnico_id', 'diagnostico', 'diagnostico_reservado',
        ];

        $query = Mantenimiento::query()
            ->select($select)
            ->with([
                'hardware:Hw_Serial,Hw_Nombre,UbicacionId',
                'hardware.ubicacion:UbicacionId,UbicacionNombre',
                'tecnico:id,nombre',
            ]);

        $this->applyFilters($query, $filtros);

        $total = (clone $query)->count();
        $rows = [];
        $taken = 0;

        $query->orderByDesc('mantenimiento_Id')->chunkById(200, function ($chunk) use (&$rows, &$taken, $limit, $admin, $user, $headers) {
            foreach ($chunk as $m) {
                if ($taken >= $limit) {
                    return false;
                }
                $row = [
                    (string) $m->mantenimiento_Id,
                    (string) ($m->Hw_Serial ?? ''),
                    (string) ($m->hardware->Hw_Nombre ?? ''),
                    $m->tipo === 'correctivo' ? 'Correctivo' : 'Preventivo',
                    $m->etiquetaEstado(),
                    optional($m->fecha_programada)->format('d/m/Y') ?? '',
                    optional($m->fecha_realizacion ?? $m->mantenimiento_fecha)->format('d/m/Y') ?? '',
                    (string) ($m->tecnico->nombre ?? $m->mantenimiento_Realiza ?? ''),
                ];
                if ($admin) {
                    $row[] = $m->diagnosticoVisiblePara($user)
                        ? (string) ($m->diagnostico ?? '')
                        : '';
                }
                $rows[] = array_slice($row, 0, count($headers));
                $taken++;
            }
        }, 'mantenimiento_Id');

        return new ReportResult(
            key: 'mantenimientos',
            titulo: 'Mantenimientos',
            headers: $headers,
            rows: $rows,
            summary: [
                'Total' => $total,
                'En PDF' => count($rows),
            ],
            appliedFilters: $this->filters->etiquetas($filtros),
            paper: 'landscape',
            truncated: $total > $limit,
            totalMatched: $total,
            rowLimit: $limit,
        );
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function applyFilters(Builder $query, array $filtros): void
    {
        if (! empty($filtros['categoria']) && in_array($filtros['categoria'], ['preventivo', 'correctivo'], true)) {
            $query->where('tipo', $filtros['categoria']);
        }
        if (! empty($filtros['estado']) && in_array($filtros['estado'], ['programado', 'en_proceso', 'completado', 'cancelado'], true)) {
            $query->where('estado', $filtros['estado']);
        }
        if (($filtros['estado'] ?? '') === 'vencido') {
            $hoy = now()->toDateString();
            $query->where('estado', 'programado')->whereDate('fecha_programada', '<', $hoy);
        }
        if (! empty($filtros['sede']) || ! empty($filtros['ubicacion'])) {
            $query->whereHas('hardware', function (Builder $q) use ($filtros) {
                if (! empty($filtros['ubicacion'])) {
                    $q->where('UbicacionId', $filtros['ubicacion']);
                }
                if (! empty($filtros['sede'])) {
                    $ids = Ubicacion::query()->where('UbicacionNombre', $filtros['sede'])->pluck('UbicacionId');
                    $q->whereIn('UbicacionId', $ids);
                }
            });
        }
        if (! empty($filtros['desde'])) {
            $query->where(function (Builder $q) use ($filtros) {
                $q->whereDate('fecha_programada', '>=', $filtros['desde'])
                    ->orWhereDate('fecha_realizacion', '>=', $filtros['desde'])
                    ->orWhereDate('mantenimiento_fecha', '>=', $filtros['desde']);
            });
        }
        if (! empty($filtros['hasta'])) {
            $query->where(function (Builder $q) use ($filtros) {
                $q->whereDate('fecha_programada', '<=', $filtros['hasta'])
                    ->orWhereDate('fecha_realizacion', '<=', $filtros['hasta'])
                    ->orWhereDate('mantenimiento_fecha', '<=', $filtros['hasta']);
            });
        }
    }
}
