<?php

namespace App\Services;

use App\Mail\AlertasResumenMail;
use App\Models\AlertaNotificacion;
use App\Services\Alertas\AlertTypeProvider;
use App\Services\Alertas\AsignacionAlertProvider;
use App\Services\Alertas\GarantiaAlertProvider;
use App\Services\Alertas\LeasingAlertProvider;
use App\Services\Alertas\LicenciaAlertProvider;
use App\Services\Alertas\MantenimientoAlertProvider;
use App\Services\Alertas\RenovacionAlertProvider;
use App\Support\IndumaEmail;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AlertasInventario
{
    /** @var list<AlertTypeProvider> */
    private array $providers;

    /**
     * @param  list<AlertTypeProvider>|null  $providers
     */
    public function __construct(?array $providers = null)
    {
        // Extensible: futuros providers (licencias) se registran aquí sin tocar el orquestador.
        $this->providers = $providers ?? [
            new AsignacionAlertProvider,
            new MantenimientoAlertProvider,
            new LeasingAlertProvider,
            new RenovacionAlertProvider,
            new GarantiaAlertProvider,
            new LicenciaAlertProvider,
        ];
    }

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

    public function maxRetries(): int
    {
        return max(1, (int) config('alerts.max_retries', 3));
    }

    /**
     * Destinatarios configurables (ENV), validados @induma.com.co.
     *
     * @return list<string>
     */
    public function recipients(): array
    {
        $raw = (string) config('alerts.email_recipients', 'practicante.infra@induma.com.co');
        $parts = preg_split('/[\s,;]+/', $raw) ?: [];

        return collect($parts)
            ->map(fn ($e) => strtolower(trim((string) $e)))
            ->filter(fn ($e) => $e !== '' && IndumaEmail::isValid($e))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Umbral de dedupe: 15 (crítico) o 30 (aviso), según severidad / config.
     */
    public function umbralForItem(array $item): string
    {
        $critical = (string) $this->criticalDays();
        $warn = (string) $this->warnDays();

        return ($item['severidad'] ?? '') === 'critica' ? $critical : $warn;
    }

    public function dedupeKey(string $tipo, string $serial, string $umbral, string $destinatario, int|string|null $mantenimientoId = null): string
    {
        $base = strtolower($tipo.'|'.$serial.'|'.$umbral.'|'.$destinatario);
        if ($mantenimientoId !== null && $mantenimientoId !== '') {
            $base .= '|'.$mantenimientoId;
        }

        return hash('sha256', $base);
    }

    /**
     * Snapshot de config relevante para auditoría (sin secretos).
     *
     * @return array<string, mixed>
     */
    public function configAudit(): array
    {
        return [
            'mail_mailer' => config('mail.default'),
            'mail_host' => config('mail.mailers.smtp.host'),
            'mail_port' => config('mail.mailers.smtp.port'),
            'mail_from' => config('mail.from.address'),
            'alert_email_enabled' => config('alerts.email_enabled'),
            'alert_warn_days' => $this->warnDays(),
            'alert_critical_days' => $this->criticalDays(),
            'alert_mant_ciclo' => $this->mantenimientoCicloDias(),
            'alert_schedule_hour' => (int) config('alerts.schedule_hour', 7),
            'alert_max_retries' => $this->maxRetries(),
            'recipients_configured' => $this->recipients(),
        ];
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
                'mantenimiento' => $items->filter(fn ($item) => str_starts_with((string) ($item['tipo'] ?? ''), 'mantenimiento_'))->count(),
                'leasing' => $items->whereIn('tipo', ['leasing_vencido', 'leasing_proximo', 'renovacion_vencida', 'renovacion_proxima'])->count(),
                'garantia' => $items->whereIn('tipo', ['garantia_vencida', 'garantia_proxima'])->count(),
                'licencia' => $items->filter(fn ($item) => str_starts_with((string) ($item['tipo'] ?? ''), 'licencia_'))->count(),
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

        $items = collect();
        foreach ($this->providers as $provider) {
            $items = $items->merge($provider->detect($hoy, $warn, $critical));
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
     * Envía resumen por correo a destinatarios configurados, con dedupe e historial.
     * Los fallos por destinatario no cortan el lote. Las alertas in-app no dependen de esto.
     *
     * @return array{
     *   sent:int,
     *   failed:int,
     *   omitted:int,
     *   skipped:string|null,
     *   recipients:list<string>,
     *   records:int
     * }
     */
    public function notificarAdmins(?Carbon $hoy = null, bool $force = false): array
    {
        $audit = $this->configAudit();

        if (! $this->mailEnabled()) {
            $this->omitAllActive($hoy, 'Correo no habilitado (mailer log/array o ALERT_EMAIL_ENABLED=false). Solo alertas in-app.', $audit);

            return [
                'sent' => 0,
                'failed' => 0,
                'omitted' => 0,
                'skipped' => 'Correo no habilitado (mailer log/array o ALERT_EMAIL_ENABLED=false). Solo alertas in-app.',
                'recipients' => [],
                'records' => 0,
            ];
        }

        $resumen = $this->resumen($hoy);
        if ($resumen['total'] === 0) {
            return [
                'sent' => 0,
                'failed' => 0,
                'omitted' => 0,
                'skipped' => 'Sin alertas activas.',
                'recipients' => [],
                'records' => 0,
            ];
        }

        $recipients = $this->recipients();
        if ($recipients === []) {
            return [
                'sent' => 0,
                'failed' => 0,
                'omitted' => 0,
                'skipped' => 'No hay destinatarios válidos @induma.com.co en ALERT_EMAIL_RECIPIENTS.',
                'recipients' => [],
                'records' => 0,
            ];
        }

        $sent = 0;
        $failed = 0;
        $omitted = 0;
        $records = 0;
        $maxRetries = $this->maxRetries();

        foreach ($recipients as $email) {
            $pendingItems = collect();

            foreach ($resumen['items'] as $item) {
                $umbral = $this->umbralForItem($item);
                $key = $this->dedupeKey(
                    (string) $item['tipo'],
                    (string) $item['serial'],
                    $umbral,
                    $email,
                    $item['licencia_id'] ?? $item['mantenimiento_id'] ?? null,
                );
                $existing = AlertaNotificacion::query()->where('dedupe_key', $key)->first();

                if ($existing && ! $force) {
                    if ($existing->estado === AlertaNotificacion::ESTADO_ENVIADO) {
                        $omitted++;
                        continue;
                    }
                    if ($existing->estado === AlertaNotificacion::ESTADO_OMITIDO) {
                        $omitted++;
                        continue;
                    }
                    if ($existing->estado === AlertaNotificacion::ESTADO_FALLIDO && $existing->intentos >= $maxRetries) {
                        $omitted++;
                        continue;
                    }
                }

                $pendingItems->push([
                    'item' => $item,
                    'umbral' => $umbral,
                    'dedupe_key' => $key,
                    'existing' => $existing,
                ]);
            }

            if ($pendingItems->isEmpty()) {
                continue;
            }

            $mailResumen = $resumen;
            $mailResumen['items'] = $pendingItems->pluck('item')->values();
            $mailResumen['total'] = $mailResumen['items']->count();
            $mailResumen['criticas'] = $mailResumen['items']->where('severidad', 'critica')->count();
            $mailResumen['avisos'] = $mailResumen['items']->where('severidad', 'aviso')->count();

            try {
                Mail::to($email)->send(new AlertasResumenMail($mailResumen));

                foreach ($pendingItems as $row) {
                    $this->upsertHistorial(
                        $row['existing'],
                        $row['dedupe_key'],
                        $row['item'],
                        $row['umbral'],
                        $email,
                        AlertaNotificacion::ESTADO_ENVIADO,
                        null,
                        $audit,
                    );
                    $records++;
                }
                $sent++;
                Log::info('alertas.notificar.enviado', [
                    'destinatario' => $email,
                    'items' => $pendingItems->count(),
                    'audit' => $audit,
                ]);
            } catch (Throwable $e) {
                $failed++;
                foreach ($pendingItems as $row) {
                    $this->upsertHistorial(
                        $row['existing'],
                        $row['dedupe_key'],
                        $row['item'],
                        $row['umbral'],
                        $email,
                        AlertaNotificacion::ESTADO_FALLIDO,
                        $e->getMessage(),
                        $audit,
                    );
                    $records++;
                }
                Log::error('alertas.notificar.fallido', [
                    'destinatario' => $email,
                    'error' => $e->getMessage(),
                    'audit' => $audit,
                ]);
            }
        }

        $skipped = null;
        if ($sent === 0 && $failed === 0 && $omitted > 0) {
            $skipped = 'Sin novedades: alertas ya notificadas (dedupe) o sin reintentos disponibles.';
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'omitted' => $omitted,
            'skipped' => $skipped,
            'recipients' => $recipients,
            'records' => $records,
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $audit
     */
    private function upsertHistorial(
        ?AlertaNotificacion $existing,
        string $dedupeKey,
        array $item,
        string $umbral,
        string $email,
        string $estado,
        ?string $error,
        array $audit,
    ): AlertaNotificacion {
        $meta = [
            'titulo' => $item['titulo'] ?? null,
            'detalle' => $item['detalle'] ?? null,
            'nombre' => $item['nombre'] ?? null,
            'severidad' => $item['severidad'] ?? null,
            // Sin Hw_FechaEntrega / Hw_FechaIngresoInventario en historial visible.
            'config' => $audit,
        ];

        if ($existing) {
            $existing->fill([
                'estado' => $estado,
                'error' => $error,
                'intentos' => (int) $existing->intentos + 1,
                'meta' => $meta,
                'notificado_at' => $estado === AlertaNotificacion::ESTADO_ENVIADO ? now() : $existing->notificado_at,
            ]);
            $existing->save();

            return $existing;
        }

        return AlertaNotificacion::create([
            'dedupe_key' => $dedupeKey,
            'tipo' => (string) $item['tipo'],
            'activo_serial' => (string) $item['serial'],
            'umbral' => $umbral,
            'destinatario' => $email,
            'canal' => 'email',
            'estado' => $estado,
            'error' => $error,
            'intentos' => 1,
            'meta' => $meta,
            'notificado_at' => $estado === AlertaNotificacion::ESTADO_ENVIADO ? now() : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $audit
     */
    private function omitAllActive(?Carbon $hoy, string $reason, array $audit): void
    {
        // No escribe filas masivas al estar deshabilitado el mailer: evita ensuciar historial en T_TI6 con log.
        Log::info('alertas.notificar.omitido', ['reason' => $reason, 'audit' => $audit]);
    }
}
