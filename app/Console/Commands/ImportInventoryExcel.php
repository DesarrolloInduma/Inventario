<?php

namespace App\Console\Commands;

use App\Services\InventoryExcelImporter;
use Illuminate\Console\Command;

class ImportInventoryExcel extends Command
{
    protected $signature = 'inventario:import-excel
                            {path : Ruta absoluta o relativa al archivo .xlsx/.xlsm}
                            {--force : Permite ejecutar fuera de local/testing}';

    protected $description = 'Importa inventario desde Excel (.xlsx/.xlsm) con mapeo flexible de encabezados en español';

    public function handle(InventoryExcelImporter $importer): int
    {
        if (! app()->environment(['local', 'testing']) && ! $this->option('force')) {
            $this->error('Por seguridad solo corre en local/testing. Use --force si está seguro.');

            return self::FAILURE;
        }

        $path = $this->argument('path');
        if (! is_file($path)) {
            $alt = base_path($path);
            $path = is_file($alt) ? $alt : $path;
        }
        if (! is_file($path)) {
            $this->error("No se encontró el archivo: {$path}");

            return self::FAILURE;
        }

        $this->info('Importando '.$path.' …');
        $report = $importer->import($path);

        $this->table(
            ['Métrica', 'Valor'],
            [
                ['Hojas', implode(', ', $report['sheets'])],
                ['Creados', $report['created']],
                ['Actualizados', $report['updated']],
                ['Omitidos', count($report['skipped'])],
                ['Errores', count($report['errors'])],
                ['Observaciones', $report['observations']],
            ]
        );

        if ($report['errors'] !== []) {
            foreach (array_slice($report['errors'], 0, 20) as $err) {
                $this->warn("{$err['sheet']} fila {$err['row']}: {$err['message']}");
            }
        }

        return self::SUCCESS;
    }
}
