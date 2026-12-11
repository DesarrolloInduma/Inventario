<?php

namespace App\Services\Alertas;

use App\Models\Hardware;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class GarantiaAlertProvider implements AlertTypeProvider
{
    public function key(): string
    {
        return 'garantia';
    }

    public function detect(Carbon $hoy, int $warnDays, int $criticalDays): Collection
    {
        $items = collect();

        Hardware::query()
            ->where('Activo', true)
            ->whereNotNull('Hw_FechaFinGarantia')
            ->orderBy('Hw_Serial')
            ->get(['Hw_Serial', 'Hw_Nombre', 'Hw_FechaFinGarantia'])
            ->each(function (Hardware $hw) use ($items, $hoy, $warnDays, $criticalDays) {
                $fecha = $hw->Hw_FechaFinGarantia?->copy()->startOfDay();
                if (! $fecha) {
                    return;
                }

                $diff = (int) round($hoy->diffInDays($fecha, false));
                $serial = (string) $hw->Hw_Serial;

                if ($diff < 0) {
                    $items->push($this->item(
                        'garantia_vencida',
                        'critica',
                        $serial,
                        $hw->Hw_Nombre,
                        'Garantía vencida',
                        'Venció el '.$fecha->format('d/m/Y').'.',
                        $fecha,
                    ));
                } elseif ($diff <= $warnDays) {
                    $items->push($this->item(
                        'garantia_proxima',
                        $diff <= $criticalDays ? 'critica' : 'aviso',
                        $serial,
                        $hw->Hw_Nombre,
                        'Garantía próxima a vencer',
                        'Vence el '.$fecha->format('d/m/Y').' (en '.$diff.' día(s)).',
                        $fecha,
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
};
