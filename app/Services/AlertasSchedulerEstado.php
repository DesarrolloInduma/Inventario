<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AlertasSchedulerEstado
{
    public const CLAVE = 'alertas:notificar';

    public function marcarExito(?Carbon $cuando = null): void
    {
        if (! Schema::hasTable('alerta_scheduler_estado')) {
            return;
        }

        $cuando = $cuando ?? now();

        DB::table('alerta_scheduler_estado')->updateOrInsert(
            ['clave' => self::CLAVE],
            ['ultima_ejecucion_exitosa' => $cuando],
        );
    }

    public function ultimaEjecucionExitosa(): ?Carbon
    {
        if (! Schema::hasTable('alerta_scheduler_estado')) {
            return null;
        }

        $valor = DB::table('alerta_scheduler_estado')
            ->where('clave', self::CLAVE)
            ->value('ultima_ejecucion_exitosa');

        return $valor ? Carbon::parse($valor) : null;
    }

    public function horasSinEjecucion(?Carbon $ahora = null): ?float
    {
        $ultima = $this->ultimaEjecucionExitosa();
        if (! $ultima) {
            return null;
        }

        $ahora = $ahora ?? now();

        return round($ultima->diffInSeconds($ahora, false) / 3600, 2);
    }

    public function estaRetrasado(int $horasLimite = 25, ?Carbon $ahora = null): bool
    {
        $ultima = $this->ultimaEjecucionExitosa();
        if (! $ultima) {
            return true;
        }

        $ahora = $ahora ?? now();

        return $ultima->lte($ahora->copy()->subHours($horasLimite));
    }

    /**
     * @return array{
     *   ultima:?Carbon,
     *   retrasado:bool,
     *   horas_sin_ejecucion:?float,
     *   limite_horas:int
     * }
     */
    public function resumenAdmin(int $horasLimite = 25, ?Carbon $ahora = null): array
    {
        $ahora = $ahora ?? now();

        return [
            'ultima' => $this->ultimaEjecucionExitosa(),
            'retrasado' => $this->estaRetrasado($horasLimite, $ahora),
            'horas_sin_ejecucion' => $this->horasSinEjecucion($ahora),
            'limite_horas' => $horasLimite,
        ];
    }
}
