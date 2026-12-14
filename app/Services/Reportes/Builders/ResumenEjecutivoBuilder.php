<?php

namespace App\Services\Reportes\Builders;

use App\Models\Cambio_de_Usuario;
use App\Models\SoftwareLicencia;
use App\Models\User;
use App\Services\AlertasInventario;
use App\Services\DashboardInteligencia;
use App\Services\HardwareHistorial;
use App\Services\Reportes\ReportResult;
use App\Services\SoftwareLicenciaEstado;

class ResumenEjecutivoBuilder
{
    public function __construct(
        private readonly DashboardInteligencia $inteligencia,
        private readonly AlertasInventario $alertas,
        private readonly SoftwareLicenciaEstado $estados,
    ) {}

    public function build(User $user): ReportResult
    {
        $admin = (bool) $user->esAdmin();
        $hoy = now('America/Bogota')->startOfDay();
        $data = $this->inteligencia->build($this->alertas, $hoy);
        $m = $data['metricas'];

        $sections = [];

        $sections[] = [
            'titulo' => 'Totales operativos',
            'filas' => [
                ['Activos totales', $m['total']],
                ['En operación', $m['activos']],
                ['Inactivos', $m['inactivos']],
                ['Asignados', $m['asignados']],
                ['Disponibles', $m['disponibles']],
                ['Mant. hechos', $m['mant_hechos']],
                ['Mant. pendientes', $m['mant_pendientes']],
                ['Mant. vencidos', $m['mant_vencidos'] ?? 0],
                ['Mant. próximos 30 días', $m['mant_proximos_30'] ?? 0],
                ['Alertas activas', $data['alertasResumen']['total']],
            ],
        ];

        $ubicacionFilas = [];
        foreach ($data['chartUbicaciones']['labels'] as $i => $label) {
            $ubicacionFilas[] = [(string) $label, (int) ($data['chartUbicaciones']['data'][$i] ?? 0)];
        }
        $sections[] = [
            'titulo' => 'Distribución por ubicación',
            'filas' => $ubicacionFilas ?: [['(sin datos)', 0]],
        ];

        $sections[] = [
            'titulo' => 'Distribución por estado',
            'filas' => [
                ['Activos', $m['activos']],
                ['Inactivos', $m['inactivos']],
            ],
        ];

        // Antigüedad solo admin (usa fechas restringidas).
        if ($admin) {
            $antFilas = [];
            foreach ($data['chartAntiguedad']['labels'] as $i => $label) {
                $antFilas[] = [(string) $label, (int) ($data['chartAntiguedad']['data'][$i] ?? 0)];
            }
            $sections[] = [
                'titulo' => 'Antigüedad del parque',
                'filas' => $antFilas,
            ];
        }

        $garantiaPorVencer = (int) ($data['alertasResumen']['por_tipo']['garantia'] ?? 0);
        $licPorVencer = SoftwareLicencia::query()
            ->select(['id', 'fecha_vencimiento'])
            ->get()
            ->filter(fn (SoftwareLicencia $l) => in_array($this->estados->estado($l, $hoy), ['por_vencer', 'vencida'], true))
            ->count();

        $vencimientos = [
            ['Mantenimientos vencidos', $m['mant_vencidos'] ?? 0],
            ['Alertas de garantía', $garantiaPorVencer],
            ['Licencias por vencer / vencidas', $licPorVencer],
        ];
        if ($admin) {
            $vencimientos[] = [
                'Bajas registradas (historial)',
                Cambio_de_Usuario::query()->where('TipoMovimiento', HardwareHistorial::TIPO_BAJA)->count(),
            ];
        }
        $sections[] = [
            'titulo' => $admin ? 'Vencimientos y bajas' : 'Vencimientos',
            'filas' => $vencimientos,
        ];

        $lic = $data['licenciasResumen'] ?? [];
        $sections[] = [
            'titulo' => 'Licencias (resumen)',
            'filas' => [
                ['Asignaciones / instalaciones', $lic['asignadas'] ?? 0],
                ['Por vencer', $lic['por_vencer'] ?? 0],
                ['Vencidas', $lic['vencidas'] ?? 0],
                ['Excesos de puestos', $lic['excesos'] ?? 0],
            ],
        ];

        return new ReportResult(
            key: 'resumen',
            titulo: 'Resumen ejecutivo',
            headers: [],
            rows: [],
            summary: [
                'Generado' => $hoy->format('d/m/Y'),
                'Rol' => $admin ? 'Administrador' : 'Consulta',
            ],
            appliedFilters: [],
            paper: 'portrait',
            truncated: false,
            totalMatched: 0,
            rowLimit: 0,
            sections: $sections,
        );
    }
}
