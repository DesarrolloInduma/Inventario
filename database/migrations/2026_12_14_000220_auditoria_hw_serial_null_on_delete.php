<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('Auditoria')) {
            return;
        }

        Schema::table('Auditoria', function (Blueprint $table) {
            $table->dropForeign(['Hw_Serial']);
        });

        Schema::table('Auditoria', function (Blueprint $table) {
            $table->string('Hw_Serial', 50)->nullable()->change();
        });

        Schema::table('Auditoria', function (Blueprint $table) {
            $table->foreign('Hw_Serial')
                ->references('Hw_Serial')
                ->on('Hardware')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('Auditoria')) {
            return;
        }

        Schema::table('Auditoria', function (Blueprint $table) {
            $table->dropForeign(['Hw_Serial']);
        });

        Schema::table('Auditoria', function (Blueprint $table) {
            $table->string('Hw_Serial', 50)->nullable(false)->change();
        });

        Schema::table('Auditoria', function (Blueprint $table) {
            $table->foreign('Hw_Serial')
                ->references('Hw_Serial')
                ->on('Hardware')
                ->cascadeOnDelete();
        });
    }
};
