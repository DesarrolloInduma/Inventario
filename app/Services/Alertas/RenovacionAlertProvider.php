<?php

namespace App\Services\Alertas;

use App\Models\Hardware;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class RenovacionAlertProvider implements AlertTypeProvider
{
    public function key(): string
    {
        return 'renovacion';
    }

    public function detect(Carbon $hoy, int $warnDays, int $criticalDays): Collection
    {
        $items = collect();

        Hardware::query()
            ->where('Activo', true)
            ->whereNotNull('Hw_FechaRenovacion')
            ->orderBy('Hw_Serial')
            ->get(['Hw_Serial', 'Hw_Nombre', 'Hw_FechaRenovacion'])
            ->each(function (Hardware $hw) use ($items, $hoy, $warnDays, $criticalDays) {
                $serial = (string) $hw->Hw_Serial;
                $fechaRen = $hw->Hw_FechaRenovacion->copy()->startOfDay();
                $diff = (int) round($hoy->diffInDays($fechaRen, false));

                if ($diff < 0) {
                    $items->push($this->item(
                        'renovacion_vencida',
                        'critica',
                        $serial,
                        $hw->Hw_Nombre,
                        'Renovación vencida',
                        'Fecha de renovación: '.$fechaRen->format('d/m/Y'),
                        $fechaRen,
                    ));
                } elseif ($diff <= $warnDays) {
                    $items->push($this->item(
                        'renovacion_proxima',
                        $diff <= $criticalDays ? 'critica' : 'aviso',
                        $serial,
                        $hw->Hw_Nombre,
                        'Renovación próxima',
                        'Fecha de renovación: '.$fechaRen->format('d/m/Y').' (en '.$diff.' día(s))',
                        $fechaRen,
                    ));
                }
            });

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function item(
        string $tipo,
        string $severidad,
        string $serial,
        ?string $nombre,
        string $titulo,
        string $detalle,
        ?Carbon $fecha,
    ): array {
        return [
            'tipo' => $tipo,
            'severidad' => $severidad,
            'serial' => $serial,
            'nombre' => $nombre,
            'titulo' => $titulo,
            'detalle' => $detalle,
            'fecha' => $fecha,
            'url' => route('hardware.show', $serial),
        ];
    }
}
