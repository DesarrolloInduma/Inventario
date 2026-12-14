<?php

namespace App\Console\Commands;

use App\Services\AlertasInventario;
use App\Services\AlertasSchedulerEstado;
use Illuminate\Console\Command;

class NotificarAlertas extends Command
{
    protected $signature = 'alertas:notificar
                            {--force : Ignora dedupe de envíos previos exitosos}
                            {--dry-run : Solo muestra qué se enviaría, sin correo ni historial}';

    protected $description = 'Envía por correo el resumen de alertas a destinatarios @induma.com.co (ALERT_EMAIL_RECIPIENTS)';

    public function handle(AlertasInventario $alertas, AlertasSchedulerEstado $scheduler): int
    {
        if ($this->option('dry-run')) {
            $resumen = $alertas->resumen();
            $recipients = $alertas->recipients();
            $this->info('Dry-run: '.$resumen['total'].' alerta(s); destinatarios: '.(
                $recipients === [] ? '(ninguno válido)' : implode(', ', $recipients)
            ));
            $this->line('mail_enabled='.($alertas->mailEnabled() ? 'true' : 'false'));
            $this->line('config='.json_encode($alertas->configAudit(), JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $resultado = $alertas->notificarAdmins(force: (bool) $this->option('force'));

        if ($resultado['skipped']) {
            $this->warn($resultado['skipped']);
        }

        $this->info(sprintf(
            'Enviados=%d Fallidos=%d Omitidos=%d Registros=%d',
            $resultado['sent'],
            $resultado['failed'],
            $resultado['omitted'],
            $resultado['records'],
        ));

        if ($resultado['recipients'] !== []) {
            $this->line('Destinatarios: '.implode(', ', $resultado['recipients']));
        }

        $falloTotal = $resultado['failed'] > 0 && $resultado['sent'] === 0;

        if (! $falloTotal) {
            $scheduler->marcarExito();
        }

        return $falloTotal ? self::FAILURE : self::SUCCESS;
    }
}
