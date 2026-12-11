<?php

use App\Services\MantenimientoBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('Tecnico')) {
            Schema::create('Tecnico', function (Blueprint $table) {
                $table->increments('id');
                $table->string('nombre', 80);
                $table->boolean('activo')->default(true);
            });
        }

        Schema::table('Mantenimiento', function (Blueprint $table) {
            if (! Schema::hasColumn('Mantenimiento', 'tipo')) {
                $table->string('tipo', 20)->nullable();
            }
            if (! Schema::hasColumn('Mantenimiento', 'estado')) {
                $table->string('estado', 20)->nullable();
            }
            if (! Schema::hasColumn('Mantenimiento', 'fecha_programada')) {
                $table->date('fecha_programada')->nullable();
            }
            if (! Schema::hasColumn('Mantenimiento', 'fecha_realizacion')) {
                $table->date('fecha_realizacion')->nullable();
            }
            if (! Schema::hasColumn('Mantenimiento', 'tecnico_id')) {
                $table->unsignedInteger('tecnico_id')->nullable();
            }
            if (! Schema::hasColumn('Mantenimiento', 'diagnostico')) {
                $table->text('diagnostico')->nullable();
            }
            if (! Schema::hasColumn('Mantenimiento', 'actividades_realizadas')) {
                $table->text('actividades_realizadas')->nullable();
            }
            if (! Schema::hasColumn('Mantenimiento', 'diagnostico_reservado')) {
                $table->boolean('diagnostico_reservado')->default(false);
            }
        });

        MantenimientoBackfill::run();
    }

    public function down(): void
    {
        Schema::table('Mantenimiento', function (Blueprint $table) {
            foreach ([
                'tipo',
                'estado',
                'fecha_programada',
                'fecha_realizacion',
                'tecnico_id',
                'diagnostico',
                'actividades_realizadas',
                'diagnostico_reservado',
            ] as $column) {
                if (Schema::hasColumn('Mantenimiento', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::dropIfExists('Tecnico');
    }
};
