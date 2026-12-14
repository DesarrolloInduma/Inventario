<?php

namespace App\Services;

use App\Models\SoftwareLicencia;
use Carbon\Carbon;

class SoftwareLicenciaEstado
{
    public function hoyBogota(?Carbon $hoy = null): Carbon
    {
        return ($hoy ?? now('America/Bogota'))->copy()->timezone('America/Bogota')->startOfDay();
    }

    /**
     * vigente | por_vencer | vencida | perpetua
     * "Vence hoy" cuenta como por_vencer (días restantes = 0).
     */
    public function estado(SoftwareLicencia $licencia, ?Carbon $hoy = null): string
    {
        $hoy = $this->hoyBogota($hoy);
        $fin = $licencia->fecha_vencimiento;

        if ($fin === null) {
            return 'perpetua';
        }

        // La fecha en BD es calendario (sin hora); se interpreta en America/Bogota.
        $fin = $this->fechaCalendarioBogota($fin);

        if ($fin->lt($hoy)) {
            return 'vencida';
        }

        $limite = $hoy->copy()->addDays(30);
        if ($fin->lte($limite)) {
            return 'por_vencer';
        }

        return 'vigente';
    }

    public function diasRestantes(SoftwareLicencia $licencia, ?Carbon $hoy = null): ?int
    {
        if ($licencia->fecha_vencimiento === null) {
            return null;
        }

        $hoy = $this->hoyBogota($hoy);
        $fin = $this->fechaCalendarioBogota($licencia->fecha_vencimiento);

        return (int) $hoy->diffInDays($fin, false);
    }

    private function fechaCalendarioBogota(mixed $fecha): Carbon
    {
        $dia = $fecha instanceof Carbon
            ? $fecha->toDateString()
            : Carbon::parse((string) $fecha)->toDateString();

        return Carbon::parse($dia, 'America/Bogota')->startOfDay();
    }

    public function etiqueta(string $estado): string
    {
        return match ($estado) {
            'vigente' => 'Vigente',
            'por_vencer' => 'Por vencer',
            'vencida' => 'Vencida',
            'perpetua' => 'Perpetua',
            default => ucfirst($estado),
        };
    }
}
