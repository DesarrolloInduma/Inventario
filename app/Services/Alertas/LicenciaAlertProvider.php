<?php

namespace App\Services\Alertas;

use App\Models\SoftwareInstalacion;
use App\Models\SoftwareLicencia;
use App\Services\SoftwareLicenciaEstado;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class LicenciaAlertProvider implements AlertTypeProvider
{
    public function key(): string
    {
        return 'licencia';
    }

    public function detect(Carbon $hoy, int $warnDays, int $criticalDays): Collection
    {
        $estadoSvc = app(SoftwareLicenciaEstado::class);
        $hoy = $estadoSvc->hoyBogota($hoy);
        $items = collect();

        $licencias = SoftwareLicencia::query()
            ->with(['software', 'instalaciones'])
            ->get();

        foreach ($licencias as $licencia) {
            $estado = $estadoSvc->estado($licencia, $hoy);
            $nombre = $licencia->software?->Software_Nombre ?? ('Software #'.$licencia->software_id);
            $serialRef = 'LIC-'.$licencia->id;

            if (in_array($estado, ['por_vencer', 'vencida'], true) && $licencia->fecha_vencimiento) {
                $dias = $estadoSvc->diasRestantes($licencia, $hoy);
                $severidad = ($estado === 'vencida' || ($dias !== null && $dias <= $criticalDays))
                    ? 'critica'
                    : 'aviso';

                $items->push([
                    'tipo' => 'licencia_vencimiento',
                    'severidad' => $severidad,
                    'titulo' => $estado === 'vencida' ? 'Licencia vencida' : 'Licencia por vencer',
                    'detalle' => $estado === 'vencida'
                        ? "La licencia #{$licencia->id} de {$nombre} venció el ".$licencia->fecha_vencimiento->format('d/m/Y').'.'
                        : "La licencia #{$licencia->id} de {$nombre} vence el ".$licencia->fecha_vencimiento->format('d/m/Y')." (faltan {$dias} día(s)).",
                    'serial' => $serialRef,
                    'nombre' => $nombre,
                    'fecha' => $licencia->fecha_vencimiento->copy()->startOfDay(),
                    'licencia_id' => $licencia->id,
                    'url' => route('softlic.show', $licencia->software_id),
                ]);
            }

            $puestos = $licencia->puestos_autorizados;
            if ($puestos !== null) {
                $usados = $licencia->instalaciones->count();
                if ($usados > (int) $puestos) {
                    $items->push([
                        'tipo' => 'licencia_exceso',
                        'severidad' => 'critica',
                        'titulo' => 'Exceso de puestos de licencia',
                        'detalle' => "La licencia #{$licencia->id} de {$nombre} tiene {$usados} instalación(es) y solo {$puestos} puesto(s) autorizado(s).",
                        'serial' => $serialRef,
                        'nombre' => $nombre,
                        'fecha' => $hoy->copy(),
                        'licencia_id' => $licencia->id,
                        'url' => route('softlic.show', $licencia->software_id),
                    ]);
                }
            }
        }

        // Instalaciones sin licencia (detección operativa como aviso).
        $sinLicencia = SoftwareInstalacion::query()
            ->with('software')
            ->whereNull('licencia_id')
            ->get();
        foreach ($sinLicencia as $inst) {
            $nombre = $inst->software?->Software_Nombre ?? ('Software #'.$inst->software_id);
            $items->push([
                'tipo' => 'licencia_sin_relacion',
                'severidad' => 'aviso',
                'titulo' => 'Instalación sin licencia',
                'detalle' => "La instalación #{$inst->id} de {$nombre}".($inst->Hw_Serial ? " en {$inst->Hw_Serial}" : '').' no tiene licencia relacionada.',
                'serial' => $inst->Hw_Serial ?: ('INST-'.$inst->id),
                'nombre' => $nombre,
                'fecha' => $hoy->copy(),
                'licencia_id' => null,
                'url' => route('softlic.show', $inst->software_id),
            ]);
        }

        return $items->values();
    }
}
