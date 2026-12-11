<?php

namespace App\Services\Alertas;

use App\Models\Hardware;
use App\Models\Mantenimiento;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class MantenimientoAlertProvider implements AlertTypeProvider
{
    public function key(): string
    {
        return 'mantenimiento';
    }

    public function detect(Carbon $hoy, int $warnDays, int $criticalDays): Collection
    {
        $items = $this->ciclo($hoy, $warnDays, $criticalDays);

        return $items->merge($this->programados($hoy, $warnDays, $criticalDays));
    }

    private function ciclo(Carbon $hoy, int $warnDays, int $criticalDays): Collection
    {
        $ciclo = max(30, (int) config('alerts.mantenimiento_ciclo_dias', 180));
        $items = collect();

        $completados = Mantenimiento::query()
            ->where(function ($query) {
                $query->where('estado', 'completado')->orWhereNull('estado');
            })
            ->get(['mantenimiento_Id', 'Hw_Serial', 'mantenimiento_fecha', 'fecha_realizacion']);

        $ultimos = [];
        foreach ($completados as $mantenimiento) {
            $serial = (string) $mantenimiento->Hw_Serial;
            $fecha = $mantenimiento->fecha_realizacion ?? $mantenimiento->mantenimiento_fecha;
            if (! $fecha) {
                continue;
            }
            $fecha = Carbon::parse($fecha)->startOfDay();
            if (! isset($ultimos[$serial]) || $fecha->gt($ultimos[$serial]['fecha'])) {
                $ultimos[$serial] = [
                    'fecha' => $fecha,
                    'id' => (int) $mantenimiento->mantenimiento_Id,
                ];
            }
        }

        Hardware::query()
            ->where('Activo', true)
            ->orderBy('Hw_Serial')
            ->get(['Hw_Serial', 'Hw_Nombre', 'Hw_FechaIngresoInventario', 'Hw_FechaEntrega'])
            ->each(function (Hardware $hw) use ($items, $ultimos, $hoy, $warnDays, $criticalDays, $ciclo) {
                $serial = (string) $hw->Hw_Serial;
                $ultimo = $ultimos[$serial] ?? null;
                $baseMant = $ultimo['fecha'] ?? ($hw->Hw_FechaIngresoInventario?->copy()->startOfDay()
                    ?? $hw->Hw_FechaEntrega?->copy()->startOfDay());

                if (! $baseMant) {
                    return;
                }

                $vencimientoMant = $baseMant->copy()->addDays($ciclo);
                $diff = (int) round($hoy->diffInDays($vencimientoMant, false));
                $mantId = $ultimo['id'] ?? 0;

                if ($diff < 0) {
                    $items->push($this->item(
                        'mantenimiento_ciclo',
                        'critica',
                        $serial,
                        $hw->Hw_Nombre,
                        'Mantenimiento vencido',
                        'Venció el '.$vencimientoMant->format('d/m/Y').' (ciclo '.$ciclo.' días).',
                        $vencimientoMant,
                        $mantId,
                        route('hardware.show', $serial),
                    ));
                } elseif ($diff <= $warnDays) {
                    $items->push($this->item(
                        'mantenimiento_ciclo',
                        $diff <= $criticalDays ? 'critica' : 'aviso',
                        $serial,
                        $hw->Hw_Nombre,
                        'Mantenimiento próximo',
                        'Vence el '.$vencimientoMant->format('d/m/Y').' (en '.$diff.' día(s)).',
                        $vencimientoMant,
                        $mantId,
                        route('hardware.show', $serial),
                    ));
                }
            });

        return $items;
    }

    private function programados(Carbon $hoy, int $warnDays, int $criticalDays): Collection
    {
        $items = collect();

        Mantenimiento::query()
            ->with('hardware')
            ->whereIn('estado', ['programado', 'en_proceso'])
            ->whereNotNull('fecha_programada')
            ->orderBy('mantenimiento_Id')
            ->get()
            ->each(function (Mantenimiento $mantenimiento) use ($items, $hoy, $warnDays, $criticalDays) {
                $hardware = $mantenimiento->hardware;
                if ($hardware && ! $hardware->Activo) {
                    return;
                }

                $fecha = $mantenimiento->fecha_programada?->copy()->startOfDay();
                if (! $fecha) {
                    return;
                }

                $diff = (int) round($hoy->diffInDays($fecha, false));
                $serial = (string) $mantenimiento->Hw_Serial;
                $nombre = $hardware?->Hw_Nombre;
                $id = (int) $mantenimiento->mantenimiento_Id;
                $url = route('mant.show', $id);

                if ($diff < 0 && $mantenimiento->estado === 'programado') {
                    $items->push($this->item(
                        'mantenimiento_vencido',
                        'critica',
                        $serial,
                        $nombre,
                        'Mantenimiento programado vencido',
                        'Estaba programado para el '.$fecha->format('d/m/Y').'.',
                        $fecha,
                        $id,
                        $url,
                    ));

                    return;
                }

                if ($diff >= 0 && $diff <= $warnDays) {
                    $items->push($this->item(
                        'mantenimiento_programado',
                        $diff <= $criticalDays ? 'critica' : 'aviso',
                        $serial,
                        $nombre,
                        'Mantenimiento programado',
                        'Programado para el '.$fecha->format('d/m/Y').' (en '.$diff.' día(s)).',
                        $fecha,
                        $id,
                        $url,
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
        int $mantenimientoId,
        string $url,
    ): array {
        return [
            'tipo' => $tipo,
            'severidad' => $severidad,
            'serial' => $serial,
            'nombre' => $nombre,
            'titulo' => $titulo,
            'detalle' => $detalle,
            'fecha' => $fecha,
            'url' => $url,
            'mantenimiento_id' => $mantenimientoId,
        ];
    }
}
