<?php

namespace App\Console\Commands;

use App\Services\AlertasInventario;
use Illuminate\Console\Command;

class NotificarAlertas extends Command
{
    protected $signature = 'alertas:notificar';

    protected $description = 'Envía por correo el resumen de alertas a administradores @induma.com (si el mail está habilitado)';

    public function handle(AlertasInventario $alertas): int
    {
        $resultado = $alertas->notificarAdmins();

        if ($resultado['skipped']) {
            $this->warn($resultado['skipped']);

            return self::SUCCESS;
        }

        $this->info('Enviado a: '.implode(', ', $resultado['recipients']));

        return self::SUCCESS;
    }
}
