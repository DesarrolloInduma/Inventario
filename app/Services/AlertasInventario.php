<?php

namespace App\Services;

use App\Mail\AlertasResumenMail;
use App\Models\Hardware;
use App\Models\Mantenimiento;
use App\Models\User;
use App\Support\IndumaEmail;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class AlertasInventario
{
    public function criticalDays(): int
    {
        return max(1, (int) config('alerts.critical_days', 15));
    }

    public function warnDays(): int
    {
        return max($this->criticalDays(), (int) config('alerts.warn_days', 30));
    }

    public function mantenimientoCicloDias(): int
    {
        return max(30, (int) config('alerts.mantenimiento_ciclo_dias', 180));
    }

    public function mailEnabled(): bool
    {
        $forced = config('alerts.email_enabled');
        if (is_bool($forced)) {
            return $forced;
        }

        $mailer = (string) config('mail.default');

        return ! in_array($mailer, ['array', 'log', ''], true);
    }

    /**
     * @return array{
     *   total:int,
     *   criticas:int,
     *   avisos:int,
     *   por_tipo:array<string,int>,
     *   items:Collection<int,array<string,mixed>>,
     *   umbrales:array<string,int>,
     *   mail_enabled:bool
     * }
     */
    public function resumen(?Carbon $hoy = null): array
    {
        $items = $this->items($hoy);

        return [
            'total' => $items->count(),
            'criticas' => $items->where('severidad', 'critica')->count(),
            'avisos' => $items->where('severidad', 'aviso')->count(),
            'por_tipo' => [
                'mantenimiento' => $items->whereIn('tipo', ['mantenimiento_vencido', 'mantenimiento_proximo'])->count(),
                'leasing' => $items->whereIn('tipo', ['leasing_vencido', 'leasing_proximo', 'renovacion_vencida', 'renovacion_proxima'])->count(),
                'sin_responsable' => $items->where('tipo', 'sin_responsable')->count(),
                'sin_ubicacion' => $items->where('tipo', 'sin_ubicacion')->count(),
            ],
            'items' => $items,
            'umbrales' => [
                'critical_days' => $this->criticalDays(),
                'warn_days' => $this->warnDays(),
                'mantenimiento_ciclo_dias' => $this->mantenimientoCicloDias(),
            ],
            'mail_enabled' => $this->mailEnabled(),
        ];
    }

    /**
     * @return Collection<int, array<string,mixed>>
     */
    public function items(?Carbon $hoy = null): Collection
    {
        $hoy = ($hoy ?? now())->copy()->startOfDay();
        $warn = $this->warnDays();
        $critical = $this->criticalDays();
        $ciclo = $this->mantenimientoCicloDias();

        $ultimosMant = Mantenimiento::query()
            ->select('Hw_Serial', DB::raw('MAX(mantenimiento_fecha) as ultima'))
            ->groupBy('Hw_Serial')
            ->pluck('ultima', 'Hw_Serial');

        $equipos = Hardware::query()
            ->with(['leasing'])
            ->where('Activo', true)
            ->orderBy('Hw_Serial')
            ->get();

        $items = collect();

        foreach ($equipos as $hw) {
            $serial = (string) $hw->Hw_Serial;

            if ($this->sinValor($hw->UsuarioInvID)) {
                $items->push($this->item(
                    'sin_responsable',
                    'aviso',
                    $serial,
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
                    $serial,
                    $hw->Hw_Nombre,
                    'Equipo sin ubicación',
                    'No tiene UbicacionId.',
                    null,
                ));
            }

            $baseMant = $ultimosMant[$serial] ?? null;
            $baseMant = $baseMant
                ? Carbon::parse($baseMant)->startOfDay()
                : ($hw->Hw_FechaIngresoInventario?->copy()->startOfDay()
                    ?? $hw->Hw_FechaEntrega?->copy()->startOfDay());

            if ($baseMant) {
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
                } elseif ($diff <= $warn) {
                    $items->push($this->item(
                        'mantenimiento_proximo',
                        $diff <= $critical ? 'critica' : 'aviso',
                        $serial,
                        $hw->Hw_Nombre,
                        'Mantenimiento próximo',
                        'Vence el '.$vencimientoMant->format('d/m/Y').' (en '.$diff.' día(s)).',
                        $vencimientoMant,
                    ));
                }
            }

            $fechaLeasing = $hw->leasing?->FechaVencimiento
                ? Carbon::parse($hw->leasing->FechaVencimiento)->startOfDay()
                : null;
            if ($fechaLeasing) {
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
                } elseif ($diff <= $warn) {
                    $items->push($this->item(
                        'leasing_proximo',
                        $diff <= $critical ? 'critica' : 'aviso',
                        $serial,
                        $hw->Hw_Nombre,
                        'Leasing próximo a vencer',
                        trim($entidad.' · vence el '.$fechaLeasing->format('d/m/Y').' (en '.$diff.' día(s))'),
                        $fechaLeasing,
                    ));
                }
            }

            if ($hw->Hw_FechaRenovacion) {
                $fechaRen = $hw->Hw_FechaRenovacion->copy()->startOfDay();
                $diff = (int) round($hoy->diffInDays($fechaRen, false));
                if ($diff < 0) {
                    $items->push($this->item(
                        'renovacion_vencida',
                        'critica',
                        $serial,
                        $hw->Hw_Nombre,
                        'Renovación vencida',
                        'Hw_FechaRenovacion: '.$fechaRen->format('d/m/Y'),
                        $fechaRen,
                    ));
                } elseif ($diff <= $warn) {
                    $items->push($this->item(
                        'renovacion_proxima',
                        $diff <= $critical ? 'critica' : 'aviso',
                        $serial,
                        $hw->Hw_Nombre,
                        'Renovación próxima',
                        'Hw_FechaRenovacion: '.$fechaRen->format('d/m/Y').' (en '.$diff.' día(s))',
                        $fechaRen,
                    ));
                }
            }
        }

        return $items
            ->sortBy([
                fn ($a) => $a['severidad'] === 'critica' ? 0 : 1,
                fn ($a) => $a['fecha']?->timestamp ?? PHP_INT_MAX,
                fn ($a) => $a['serial'],
            ])
            ->values();
    }

    /**
     * @return array{sent:int, skipped:string|null, recipients:list<string>}
     */
    public function notificarAdmins(?Carbon $hoy = null): array
    {
        if (! $this->mailEnabled()) {
            return [
                'sent' => 0,
                'skipped' => 'Correo no habilitado (mailer log/array o ALERT_EMAIL_ENABLED=false). Solo alertas in-app.',
                'recipients' => [],
            ];
        }

        $resumen = $this->resumen($hoy);
        if ($resumen['total'] === 0) {
            return ['sent' => 0, 'skipped' => 'Sin alertas activas.', 'recipients' => []];
        }

        $recipients = User::query()
            ->where('role', 'admin')
            ->where('activo', true)
            ->get()
            ->filter(fn (User $u) => IndumaEmail::isValid($u->email))
            ->pluck('email')
            ->unique()
            ->values()
            ->all();

        if ($recipients === []) {
            return [
                'sent' => 0,
                'skipped' => 'No hay administradores activos con correo @induma.com.',
                'recipients' => [],
            ];
        }

        foreach ($recipients as $email) {
            Mail::to($email)->send(new AlertasResumenMail($resumen));
        }

        return ['sent' => count($recipients), 'skipped' => null, 'recipients' => $recipients];
    }

    private function sinValor(mixed $value): bool
    {
        return $value === null || $value === '' || $value === 0 || $value === '0';
    }

    /**
     * @return array<string,mixed>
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
