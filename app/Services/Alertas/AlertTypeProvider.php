<?php

namespace App\Services\Alertas;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Contrato extensible para futuros tipos (licencias, etc.).
 * Registrar cada tipo como provider; no reescribir el orquestador.
 */
interface AlertTypeProvider
{
    public function key(): string;

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function detect(Carbon $hoy, int $warnDays, int $criticalDays): Collection;
}
