<?php

namespace App\Services\Reportes\Builders;

use App\Models\SoftwareLicencia;
use App\Models\User;
use App\Services\Reportes\ReportFilterValidator;
use App\Services\Reportes\ReportResult;
use App\Services\SoftwareLicenciaEstado;

class SoftwareLicenciasBuilder
{
    public function __construct(
        private readonly ReportFilterValidator $filters,
        private readonly SoftwareLicenciaEstado $estados,
    ) {}

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function build(array $filtros, User $user): ReportResult
    {
        $limit = (int) config('reportes.max_rows', 3000);
        // Lista explícita: nunca clave, documento_*, observaciones privadas de soporte.
        $headers = ['Producto', 'Versión', 'Tipo licencia', 'Inicio', 'Vencimiento', 'Estado', 'Puestos', 'Instalaciones', 'Proveedor'];

        $query = SoftwareLicencia::query()
            ->select([
                'id', 'software_id', 'version', 'tipo_licencia',
                'fecha_inicio', 'fecha_vencimiento', 'puestos_autorizados', 'proveedor',
            ])
            ->with([
                'software:Software_Id,Software_Nombre',
                'instalaciones:id,licencia_id',
            ]);

        if (! empty($filtros['desde'])) {
            $query->whereDate('fecha_vencimiento', '>=', $filtros['desde']);
        }
        if (! empty($filtros['hasta'])) {
            $query->whereDate('fecha_vencimiento', '<=', $filtros['hasta']);
        }

        $all = $query->orderBy('id')->get();
        $estadoFiltro = $filtros['estado'] ?? null;
        if (is_string($estadoFiltro) && in_array($estadoFiltro, ['vigente', 'por_vencer', 'vencida', 'perpetua'], true)) {
            $all = $all->filter(fn (SoftwareLicencia $l) => $this->estados->estado($l) === $estadoFiltro)->values();
        }

        $total = $all->count();
        $slice = $all->take($limit);
        $rows = [];
        foreach ($slice as $lic) {
            $rows[] = [
                (string) ($lic->software->Software_Nombre ?? '#'.$lic->software_id),
                (string) ($lic->version ?? ''),
                (string) ($lic->tipo_licencia ?? ''),
                optional($lic->fecha_inicio)->format('d/m/Y') ?? '',
                optional($lic->fecha_vencimiento)->format('d/m/Y') ?? 'Perpetua',
                $this->estados->etiqueta($this->estados->estado($lic)),
                $lic->puestos_autorizados ?? 'Ilimitado',
                $lic->instalaciones->count(),
                (string) ($lic->proveedor ?? ''),
            ];
        }

        return new ReportResult(
            key: 'software',
            titulo: 'Software y licencias',
            headers: $headers,
            rows: $rows,
            summary: [
                'Total licencias' => $total,
                'En PDF' => count($rows),
            ],
            appliedFilters: $this->filters->etiquetas($filtros),
            paper: 'landscape',
            truncated: $total > $limit,
            totalMatched: $total,
            rowLimit: $limit,
        );
    }
}
