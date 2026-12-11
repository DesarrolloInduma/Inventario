<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MantenimientoBackfill
{
    public static function run(): void
    {
        if (! Schema::hasTable('Mantenimiento') || ! Schema::hasColumn('Mantenimiento', 'estado')) {
            return;
        }

        $rows = DB::table('Mantenimiento')->get();

        foreach ($rows as $row) {
            if ($row->estado !== null && $row->estado !== '') {
                continue;
            }

            $fecha = $row->mantenimiento_fecha;

            DB::table('Mantenimiento')
                ->where('mantenimiento_Id', $row->mantenimiento_Id)
                ->update([
                    'tipo' => $row->tipo ?: 'preventivo',
                    'estado' => 'completado',
                    'fecha_programada' => $row->fecha_programada ?: $fecha,
                    'fecha_realizacion' => $row->fecha_realizacion ?: $fecha,
                    'diagnostico_reservado' => (bool) ($row->diagnostico_reservado ?? false),
                ]);
        }

        if (! Schema::hasTable('Tecnico')) {
            return;
        }

        $nombres = DB::table('Mantenimiento')
            ->whereNotNull('mantenimiento_Realiza')
            ->pluck('mantenimiento_Realiza')
            ->map(fn ($nombre) => trim((string) $nombre))
            ->filter()
            ->unique()
            ->values();

        foreach ($nombres as $nombre) {
            $existente = DB::table('Tecnico')->where('nombre', $nombre)->first();
            if (! $existente) {
                DB::table('Tecnico')->insert([
                    'nombre' => mb_substr($nombre, 0, 80),
                    'activo' => true,
                ]);
            }
        }

        foreach (DB::table('Mantenimiento')->whereNull('tecnico_id')->get() as $row) {
            $nombre = trim((string) $row->mantenimiento_Realiza);
            if ($nombre === '') {
                continue;
            }

            $tecnicoId = DB::table('Tecnico')->where('nombre', $nombre)->value('id');
            if ($tecnicoId) {
                DB::table('Mantenimiento')
                    ->where('mantenimiento_Id', $row->mantenimiento_Id)
                    ->update(['tecnico_id' => $tecnicoId]);
            }
        }
    }
}
