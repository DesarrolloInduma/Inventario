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

        foreach (self::SEDES as $sede) {
            $exists = DB::table('Ubicacion')
                ->get(['UbicacionNombre'])
                ->contains(fn ($row) => trim((string) $row->UbicacionNombre) === $sede);

            if (! $exists) {
                DB::table('Ubicacion')->insert(['UbicacionNombre' => $sede]);
            }
        }

        $keepIds = [];
        $tesoritoId = null;
        foreach (DB::table('Ubicacion')->get(['UbicacionId', 'UbicacionNombre']) as $ubicacion) {
            $nombre = trim((string) $ubicacion->UbicacionNombre);
            if (in_array($nombre, self::SEDES, true)) {
                $keepIds[] = (int) $ubicacion->UbicacionId;
            }
            if ($nombre === 'Sede Tesorito') {
                $tesoritoId = (int) $ubicacion->UbicacionId;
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
    }

    public function down(): void
    {
        // Las ubicaciones retiradas no se restauran automáticamente.
    }
};
