<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('Cambio_de_Usuario', function (Blueprint $table) {
            if (! Schema::hasColumn('Cambio_de_Usuario', 'TipoMovimiento')) {
                $table->string('TipoMovimiento', 30)->nullable()->after('Hard_Srl');
            }
            if (! Schema::hasColumn('Cambio_de_Usuario', 'ValorAnterior')) {
                $table->string('ValorAnterior', 120)->nullable()->after('TipoMovimiento');
            }
            if (! Schema::hasColumn('Cambio_de_Usuario', 'ValorNuevo')) {
                $table->string('ValorNuevo', 120)->nullable()->after('ValorAnterior');
            }
            if (! Schema::hasColumn('Cambio_de_Usuario', 'RegistradoPor')) {
                $table->string('RegistradoPor', 80)->nullable()->after('ValorNuevo');
            }
            if (! Schema::hasColumn('Cambio_de_Usuario', 'Motivo')) {
                $table->string('Motivo', 300)->nullable()->after('RegistradoPor');
            }
        });
    }

    public function down(): void
    {
        Schema::table('Cambio_de_Usuario', function (Blueprint $table) {
            foreach (['TipoMovimiento', 'ValorAnterior', 'ValorNuevo', 'RegistradoPor', 'Motivo'] as $col) {
                if (Schema::hasColumn('Cambio_de_Usuario', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};