<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('alerta_scheduler_estado')) {
            return;
        }

        Schema::create('alerta_scheduler_estado', function (Blueprint $table) {
            $table->string('clave', 50)->primary();
            $table->timestamp('ultima_ejecucion_exitosa')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerta_scheduler_estado');
    }
};
