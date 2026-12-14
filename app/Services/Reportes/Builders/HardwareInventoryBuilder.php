<?php

namespace App\Services\Reportes\Builders;

use App\Models\Hardware;
use App\Models\Ubicacion;
use App\Models\User;
use App\Services\Reportes\HardwareTipoModulo;
use App\Services\Reportes\ReportFilterValidator;
use App\Services\Reportes\ReportResult;
use Illuminate\Database\Eloquent\Builder;

class HardwareInventoryBuilder
{
    public function __construct(
        private readonly ReportFilterValidator $filters,
        private readonly HardwareTipoModulo $modulos,
    ) {}

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function build(string $key, string $titulo, string $paper, ?string $modulo, array $filtros, User $user): ReportResult
    {
        $admin = (bool) $user->esAdmin();
        $limit = (int) config('reportes.max_rows', 3000);

        $headers = $admin
            ? ['Serial', 'Equipo', 'Tipo', 'Marca', 'Modelo', 'Usuario', 'Ubicación', 'Activo', 'Estado', 'F. ingreso', 'F. entrega']
            : ['Serial', 'Equipo', 'Tipo', 'Marca', 'Modelo', 'Usuario', 'Ubicación', 'Activo', 'Estado'];

        $select = $admin
            ? [
                'Hw_Serial', 'Hw_Nombre', 'TipoID', 'ModeloID', 'UsuarioInvID', 'UbicacionId',
                'Activo', 'Hw_Estado', 'Hw_FechaIngresoInventario', 'Hw_FechaEntrega',
            ]
            : [
                'Hw_Serial', 'Hw_Nombre', 'TipoID', 'ModeloID', 'UsuarioInvID', 'UbicacionId',
                'Activo', 'Hw_Estado',
            ];

        $query = Hardware::query()
            ->select($select)
            ->with([
                'tipo:TipoID,Nombre',
                'modelo:ModeloID,Nombre,MarcaID',
                'modelo.marca:MarcaID,Nombre',
                'usuarioInv:UsuarioInvID,UsuarioInvNombre',
                'ubicacion:UbicacionId,UbicacionNombre',
            ]);

        if ($modulo !== null) {
            $ids = $this->modulos->tipos($modulo)->pluck('TipoID')->all();
            $query->whereIn('TipoID', $ids ?: [-1]);
        }

        $this->applyFilters($query, $filtros);

        $total = (clone $query)->count();
        $rows = [];
        $taken = 0;

        $query->orderBy('Hw_Serial')->chunkById(200, function ($chunk) use (&$rows, &$taken, $limit, $admin, $headers) {
            foreach ($chunk as $hw) {
                if ($taken >= $limit) {
                    return false;
                }
                $row = [
                    (string) $hw->Hw_Serial,
                    (string) ($hw->Hw_Nombre ?? ''),
                    (string) ($hw->tipo->Nombre ?? ''),
                    (string) ($hw->modelo->marca->Nombre ?? ''),
                    (string) ($hw->modelo->Nombre ?? ''),
                    (string) ($hw->usuarioInv->UsuarioInvNombre ?? ''),
                    (string) ($hw->ubicacion->UbicacionNombre ?? ''),
                    $hw->Activo ? 'Sí' : 'No',
                    (string) ($hw->Hw_Estado ?? ''),
                ];
                if ($admin) {
                    $row[] = optional($hw->Hw_FechaIngresoInventario)->format('d/m/Y') ?? '';
                    $row[] = optional($hw->Hw_FechaEntrega)->format('d/m/Y') ?? '';
                }
                // Defensa: nunca más columnas que headers.
                $rows[] = array_slice($row, 0, count($headers));
                $taken++;
            }
        }, 'Hw_Serial');

        return new ReportResult(
            key: $key,
            titulo: $titulo,
            headers: $headers,
            rows: $rows,
            summary: [
                'Total coincidencias' => $total,
                'Filas en PDF' => count($rows),
                'Activos (página)' => collect($rows)->where(fn ($r) => ($r[7] ?? '') === 'Sí')->count(),
            ],
            appliedFilters: $this->filters->etiquetas($filtros),
            paper: $paper,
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
        if (! empty($filtros['sede'])) {
            $ids = Ubicacion::query()
                ->where('UbicacionNombre', $filtros['sede'])
                ->pluck('UbicacionId');
            $query->whereIn('UbicacionId', $ids);
        }
        if (! empty($filtros['ubicacion'])) {
            $query->where('UbicacionId', $filtros['ubicacion']);
        }
        if (! empty($filtros['responsable'])) {
            $query->where('UsuarioInvID', $filtros['responsable']);
        }
        if (($filtros['estado'] ?? '') === 'activo') {
            $query->where('Activo', true);
        } elseif (($filtros['estado'] ?? '') === 'inactivo') {
            $query->where('Activo', false);
        }
        if (! empty($filtros['desde'])) {
            $query->whereDate('Hw_FechaIngresoInventario', '>=', $filtros['desde']);
        }
        if (! empty($filtros['hasta'])) {
            $query->whereDate('Hw_FechaIngresoInventario', '<=', $filtros['hasta']);
        }
    }
}
