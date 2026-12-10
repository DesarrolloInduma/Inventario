<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerta_notificaciones', function (Blueprint $table) {
            $table->id();
            $table->string('dedupe_key', 64);
            $table->string('tipo', 64);
            $table->string('activo_serial', 120)->nullable();
            $table->string('umbral', 8);
            $table->string('destinatario', 255);
            $table->string('canal', 32)->default('email');
            $table->string('estado', 16);
            $table->text('error')->nullable();
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->json('meta')->nullable();
            $table->timestamp('notificado_at')->nullable();
            $table->timestamps();

            $table->unique('dedupe_key');
            $table->index(['estado', 'created_at']);
            $table->index(['tipo', 'activo_serial']);
            $table->index('destinatario');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerta_notificaciones');
    }
};
