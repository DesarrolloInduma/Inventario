<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Mantenimiento;
use App\Models\Software_Licenciado;
use App\Models\Software_NoLicenciado;
use App\Models\UsuarioInv;
use App\Services\AlertasInventario;
use App\Services\DashboardInteligencia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardController extends Controller
{
    public function __invoke(AlertasInventario $alertas, DashboardInteligencia $inteligencia)
    {
        $data = $inteligencia->build($alertas);

        return view('dashboard', array_merge($data, [
            'totalHardware' => $data['metricas']['total'],
            'totalSoftwareLic' => Software_Licenciado::count(),
            'totalSoftwareNl' => Software_NoLicenciado::count(),
            'totalMantenimientos' => Mantenimiento::count(),
            'totalAuditorias' => Auditoria::count(),
            'totalUsuariosInv' => UsuarioInv::count(),
            'equiposInactivos' => $data['metricas']['inactivos'],
        ]));
    }

    public function exportCsv(AlertasInventario $alertas, DashboardInteligencia $inteligencia): StreamedResponse
    {
        $data = $inteligencia->build($alertas);
        $m = $data['metricas'];

        return response()->streamDownload(function () use ($data, $m) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Metrica', 'Valor']);
            fputcsv($handle, ['Activos totales', $m['total']]);
            fputcsv($handle, ['Activos', $m['activos']]);
            fputcsv($handle, ['Inactivos', $m['inactivos']]);
            fputcsv($handle, ['Asignados', $m['asignados']]);
            fputcsv($handle, ['Disponibles', $m['disponibles']]);
            fputcsv($handle, ['Mantenimientos hechos', $m['mant_hechos']]);
            fputcsv($handle, ['Mantenimientos pendientes/vencidos', $m['mant_pendientes']]);
            fputcsv($handle, ['Mantenimientos programados', $m['mant_programados'] ?? 0]);
            fputcsv($handle, ['Mantenimientos vencidos', $m['mant_vencidos'] ?? 0]);
            fputcsv($handle, ['Mantenimientos próximos 30 días', $m['mant_proximos_30'] ?? 0]);
            fputcsv($handle, ['Equipos al dia (mant.)', $m['mant_al_dia']]);
            fputcsv($handle, ['Alertas totales', $data['alertasResumen']['total']]);
            fputcsv($handle, []);
            fputcsv($handle, ['Ubicacion', 'Cantidad']);
            foreach ($data['chartUbicaciones']['labels'] as $i => $label) {
                fputcsv($handle, [$label, $data['chartUbicaciones']['data'][$i] ?? 0]);
            }
            fputcsv($handle, []);
            fputcsv($handle, ['Antiguedad', 'Cantidad']);
            foreach ($data['chartAntiguedad']['labels'] as $i => $label) {
                fputcsv($handle, [$label, $data['chartAntiguedad']['data'][$i] ?? 0]);
            }
            fclose($handle);
        }, 'dashboard-inteligencia.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
