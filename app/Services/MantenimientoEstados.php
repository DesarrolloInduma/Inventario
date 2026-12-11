<?php

namespace App\Services;

use App\Models\Mantenimiento;

class MantenimientoEstados
{
    /** @var array<string, list<string>> */
    private const TRANSICIONES = [
        'programado' => ['en_proceso', 'cancelado'],
        'en_proceso' => ['completado', 'cancelado'],
        'completado' => [],
        'cancelado' => [],
    ];

    public function puedeTransicionar(?string $actual, string $siguiente): bool
    {
        $actual = $actual ?: 'completado';

        return in_array($siguiente, self::TRANSICIONES[$actual] ?? [], true);
    }

    public function puedeEliminar(Mantenimiento $mantenimiento): bool
    {
        $estado = $mantenimiento->estado ?: 'completado';

        return in_array($estado, ['programado', 'cancelado'], true);
    }

    public function puedeEditar(Mantenimiento $mantenimiento): bool
    {
        $estado = $mantenimiento->estado ?: 'completado';

        return in_array($estado, ['programado', 'en_proceso'], true);
    }
}
