<?php

namespace App\Services\Alertas;

use App\Models\Hardware;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class LeasingAlertProvider implements AlertTypeProvider
{
    public function key(): string
    {
        return 'leasing';
    }

    public function detect(Carbon $hoy, int $warnDays, int $criticalDays): Collection
    {
        $items = collect();

        Hardware::query()
            ->with(['leasing'])
            ->where('Activo', true)
            ->orderBy('Hw_Serial')
            ->get()
            ->each(function (Hardware $hw) use ($items, $hoy, $warnDays, $criticalDays) {
                $serial = (string) $hw->Hw_Serial;
                $fechaLeasing = $hw->leasing?->FechaVencimiento
                    ? Carbon::parse($hw->leasing->FechaVencimiento)->startOfDay()
                    : null;

                if (! $fechaLeasing) {
                    return;
                }

                $diff = (int) round($hoy->diffInDays($fechaLeasing, false));
                $entidad = trim(($hw->leasing->Entidad ?? '').' '.($hw->leasing->Contrato ?? ''));

                if ($diff < 0) {
                    $items->push($this->item(
                        'leasing_vencido',
                        'critica',
                        $serial,
                        $hw->Hw_Nombre,
                        'Leasing vencido',
                        trim($entidad.' · venció el '.$fechaLeasing->format('d/m/Y')),
                        $fechaLeasing,
                    ));
                } elseif ($diff <= $warnDays) {
                    $items->push($this->item(
                        'leasing_proximo',
                        $diff <= $criticalDays ? 'critica' : 'aviso',
                        $serial,
                        $hw->Hw_Nombre,
                        'Leasing próximo a vencer',
                        trim($entidad.' · vence el '.$fechaLeasing->format('d/m/Y').' (en '.$diff.' día(s))'),
                        $fechaLeasing,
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
