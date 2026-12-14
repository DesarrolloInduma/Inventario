<?php

namespace App\Services\Reportes;

use App\Models\Tipo;
use Illuminate\Support\Collection;

class HardwareTipoModulo
{
    /**
     * @return Collection<int, Tipo>
     */
    public function tipos(string $modulo): Collection
    {
        return Tipo::query()->orderBy('Nombre')->get()->filter(function (Tipo $tipo) use ($modulo) {
            $nombre = mb_strtolower((string) $tipo->Nombre);
            $esImpresora = str_contains($nombre, 'impresor');
            $esCamara = str_contains($nombre, 'cámara') || str_contains($nombre, 'camara');

            return match ($modulo) {
                'impresoras' => $esImpresora,
                'camaras' => $esCamara,
                'computadores' => ! $esImpresora && ! $esCamara,
                default => true,
            };
        })->values();
    }
}
