<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SEDES = ['Sede Tesorito', 'Mi Casa Induma', 'PYP'];

    public function up(): void
    {
        if (! Schema::hasTable('Ubicacion')) {
            return;
        }

        $this->renameUbicacion('Sede Principal', 'Sede Tesorito');

        foreach (self::SEDES as $sede) {
            $this->ensureUbicacion($sede);
        }

        $keepIds = [];
        foreach (DB::table('Ubicacion')->get(['UbicacionId', 'UbicacionNombre']) as $ubicacion) {
            if (in_array(trim((string) $ubicacion->UbicacionNombre), self::SEDES, true)) {
                $keepIds[] = (int) $ubicacion->UbicacionId;
            }
        }

        $tesoritoId = null;
        foreach (DB::table('Ubicacion')->get(['UbicacionId', 'UbicacionNombre']) as $ubicacion) {
            if (trim((string) $ubicacion->UbicacionNombre) === 'Sede Tesorito') {
                $tesoritoId = (int) $ubicacion->UbicacionId;
                break;
            }
        }

        if ($tesoritoId && Schema::hasTable('Hardware') && Schema::hasColumn('Hardware', 'UbicacionId')) {
            DB::table('Hardware')
                ->whereNotNull('UbicacionId')
                ->whereNotIn('UbicacionId', $keepIds ?: [0])
                ->update(['UbicacionId' => $tesoritoId]);
        }

        if ($keepIds) {
            DB::table('Ubicacion')->whereNotIn('UbicacionId', $keepIds)->delete();
        }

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
        $yaExiste = DB::table('Ubicacion')
            ->get(['UbicacionNombre'])
            ->contains(fn ($row) => trim((string) $row->UbicacionNombre) === $to);

        if ($yaExiste) {
            return;
        }

        foreach (DB::table('Ubicacion')->get(['UbicacionId', 'UbicacionNombre']) as $ubicacion) {
            if (trim((string) $ubicacion->UbicacionNombre) === $from) {
                DB::table('Ubicacion')
                    ->where('UbicacionId', $ubicacion->UbicacionId)
                    ->update(['UbicacionNombre' => $to]);
            }
        }
    }

    private function ensureUbicacion(string $nombre): void
    {
        $exists = DB::table('Ubicacion')
            ->get(['UbicacionNombre'])
            ->contains(fn ($row) => trim((string) $row->UbicacionNombre) === $nombre);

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
                        $column => DB::raw('REPLACE('.$wrapped.', '.$this->quote($from).', '.$this->quote($to).')'),
                    ]);
            }
        }
    }

    private function quote(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }
};
