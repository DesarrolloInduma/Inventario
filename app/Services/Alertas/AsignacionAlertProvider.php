<?php

namespace App\Services\Alertas;

use App\Models\Hardware;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AsignacionAlertProvider implements AlertTypeProvider
{
    public function key(): string
    {
        return 'asignacion';
    }

    public function detect(Carbon $hoy, int $warnDays, int $criticalDays): Collection
    {
        $items = collect();

        Hardware::query()
            ->where('Activo', true)
            ->orderBy('Hw_Serial')
            ->get(['Hw_Serial', 'Hw_Nombre', 'UsuarioInvID', 'UbicacionId'])
            ->each(function (Hardware $hw) use ($items) {
                if ($this->sinValor($hw->UsuarioInvID)) {
                    $items->push($this->item(
                        'sin_responsable',
                        'aviso',
                        (string) $hw->Hw_Serial,
                        $hw->Hw_Nombre,
                        'Equipo sin responsable asignado',
                        'No tiene UsuarioInvID.',
                        null,
                    ));
                }

                if ($this->sinValor($hw->UbicacionId)) {
                    $items->push($this->item(
                        'sin_ubicacion',
                        'aviso',
                        (string) $hw->Hw_Serial,
                        $hw->Hw_Nombre,
                        'Equipo sin ubicación',
                        'No tiene UbicacionId.',
                        null,
                    ));
                }
            });

        return $items;
    }

    private function sinValor(mixed $value): bool
    {
        return $value === null || $value === '' || $value === 0 || $value === '0';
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
