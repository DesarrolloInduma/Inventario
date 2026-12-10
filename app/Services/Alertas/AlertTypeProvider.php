<?php

namespace App\Services\Alertas;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Contrato extensible para futuros tipos (garantías, licencias, etc.).
 * No implementar esos tipos todavía: solo registrar providers activos.
 */
interface AlertTypeProvider
{
    public function key(): string;

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function detect(Carbon $hoy, int $warnDays, int $criticalDays): Collection;
}
