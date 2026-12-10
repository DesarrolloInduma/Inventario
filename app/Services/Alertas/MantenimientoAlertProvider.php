<?php

namespace App\Services\Alertas;

use App\Models\Hardware;
use App\Models\Mantenimiento;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MantenimientoAlertProvider implements AlertTypeProvider
{
    public function key(): string
    {
        return 'mantenimiento';
    }

    public function detect(Carbon $hoy, int $warnDays, int $criticalDays): Collection
    {
        $ciclo = max(30, (int) config('alerts.mantenimiento_ciclo_dias', 180));
        $items = collect();

        $ultimosMant = Mantenimiento::query()
            ->select('Hw_Serial', DB::raw('MAX(mantenimiento_fecha) as ultima'))
            ->groupBy('Hw_Serial')
            ->pluck('ultima', 'Hw_Serial');

        Hardware::query()
            ->where('Activo', true)
            ->orderBy('Hw_Serial')
            ->get(['Hw_Serial', 'Hw_Nombre', 'Hw_FechaIngresoInventario', 'Hw_FechaEntrega'])
            ->each(function (Hardware $hw) use ($items, $ultimosMant, $hoy, $warnDays, $criticalDays, $ciclo) {
                $serial = (string) $hw->Hw_Serial;
                $baseMant = $ultimosMant[$serial] ?? null;
                $baseMant = $baseMant
                    ? Carbon::parse($baseMant)->startOfDay()
                    : ($hw->Hw_FechaIngresoInventario?->copy()->startOfDay()
                        ?? $hw->Hw_FechaEntrega?->copy()->startOfDay());

                if (! $baseMant) {
                    return;
                }

                $vencimientoMant = $baseMant->copy()->addDays($ciclo);
                $diff = (int) round($hoy->diffInDays($vencimientoMant, false));

                if ($diff < 0) {
                    $items->push($this->item(
                        'mantenimiento_vencido',
                        'critica',
                        $serial,
                        $hw->Hw_Nombre,
                        'Mantenimiento vencido',
                        'Venció el '.$vencimientoMant->format('d/m/Y').' (ciclo '.$ciclo.' días).',
                        $vencimientoMant,
                    ));
                } elseif ($diff <= $warnDays) {
                    $items->push($this->item(
                        'mantenimiento_proximo',
                        $diff <= $criticalDays ? 'critica' : 'aviso',
                        $serial,
                        $hw->Hw_Nombre,
                        'Mantenimiento próximo',
                        'Vence el '.$vencimientoMant->format('d/m/Y').' (en '.$diff.' día(s)).',
                        $vencimientoMant,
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
