<?php

namespace App\Services\Reportes\Builders;

use App\Models\Cambio_de_Usuario;
use App\Models\User;
use App\Services\Reportes\ReportFilterValidator;
use App\Services\Reportes\ReportResult;

class MovimientosBuilder
{
    public function __construct(private readonly ReportFilterValidator $filters) {}

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function build(array $filtros, User $user): ReportResult
    {
        abort_unless($user->esAdmin(), 403);

        $limit = (int) config('reportes.max_rows', 3000);
        $headers = ['Fecha', 'Serial', 'Tipo', 'Anterior', 'Nuevo', 'Registrado por', 'Motivo'];

        $query = Cambio_de_Usuario::query()
            ->select([
                'Id', 'FechaCambio', 'Hard_Srl', 'TipoMovimiento',
                'ValorAnterior', 'ValorNuevo', 'RegistradoPor', 'Motivo',
            ])
            ->where(function ($q) {
                $q->whereNull('TipoMovimiento')
                    ->orWhere('TipoMovimiento', '!=', 'baja');
            });

        if (! empty($filtros['categoria']) && in_array($filtros['categoria'], ['usuario', 'ubicacion', 'reactivacion'], true)) {
            $query->where('TipoMovimiento', $filtros['categoria']);
        }
        if (! empty($filtros['desde'])) {
            $query->whereDate('FechaCambio', '>=', $filtros['desde']);
        }
        if (! empty($filtros['hasta'])) {
            $query->whereDate('FechaCambio', '<=', $filtros['hasta']);
        }

        $total = (clone $query)->count();
        $rows = [];
        $taken = 0;
        $query->orderByDesc('Id')->chunkById(200, function ($chunk) use (&$rows, &$taken, $limit) {
            foreach ($chunk as $m) {
                if ($taken >= $limit) {
                    return false;
                }
                $rows[] = [
                    optional($m->FechaCambio)->format('d/m/Y') ?? '',
                    (string) ($m->Hard_Srl ?? ''),
                    (string) ($m->TipoMovimiento ?? 'usuario'),
                    (string) ($m->ValorAnterior ?? ''),
                    (string) ($m->ValorNuevo ?? ''),
                    (string) ($m->RegistradoPor ?? ''),
                    (string) ($m->Motivo ?? ''),
                ];
                $taken++;
            }
        }, 'Id');

        return new ReportResult(
            key: 'movimientos',
            titulo: 'Movimientos',
            headers: $headers,
            rows: $rows,
            summary: ['Total' => $total, 'En PDF' => count($rows)],
            appliedFilters: $this->filters->etiquetas($filtros),
            paper: 'landscape',
            truncated: $total > $limit,
            totalMatched: $total,
            rowLimit: $limit,
        );
    }
}
