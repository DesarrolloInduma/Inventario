<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->renameUbicacion('Sede Principal', 'Sede Tesorito');
        $this->ensureUbicacion('Sede Tesorito');
        $this->ensureUbicacion('Mi Casa Induma');
        $this->ensureUbicacion('PYP');
        $this->replaceText('Sede Principal', 'Sede Tesorito');
        $this->replaceText('sede principal', 'sede tesorito');
    }

    public function down(): void
    {
        $this->replaceText('sede tesorito', 'sede principal');
        $this->replaceText('Sede Tesorito', 'Sede Principal');
        $this->renameUbicacion('Sede Tesorito', 'Sede Principal');
    }

    private function renameUbicacion(string $from, string $to): void
    {
        if (! Schema::hasTable('Ubicacion')) {
            return;
        }

        DB::table('Ubicacion')
            ->whereRaw('RTRIM(UbicacionNombre) = ?', [$from])
            ->update(['UbicacionNombre' => $to]);
    }

    private function ensureUbicacion(string $nombre): void
    {
        if (! Schema::hasTable('Ubicacion')) {
            return;
        }

        $exists = DB::table('Ubicacion')
            ->whereRaw('RTRIM(UbicacionNombre) = ?', [$nombre])
            ->exists();

        if (! $exists) {
            DB::table('Ubicacion')->insert(['UbicacionNombre' => $nombre]);
        }
    }

    private function replaceText(string $from, string $to): void
    {
        $targets = [
            'Mantenimiento' => ['mantenimiento_Observaciones'],
            'Observaciones' => ['Observacion_Detalle'],
            'Cambio_de_Usuario' => ['ValorAnterior', 'ValorNuevo', 'UsuarioActual', 'Motivo'],
        ];

        foreach ($targets as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }

                $wrapped = DB::connection()->getQueryGrammar()->wrap($column);
                DB::table($table)
                    ->where($column, 'like', '%'.$from.'%')
                    ->update([
                        $column => DB::raw("REPLACE({$wrapped}, ".$this->quote($from).', '.$this->quote($to).')'),
                    ]);
            }
        }
    }

    private function quote(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }
};
