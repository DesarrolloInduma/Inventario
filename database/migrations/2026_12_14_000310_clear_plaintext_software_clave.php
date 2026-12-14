<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vacía Software_Clave tras migrar claves cifradas a software_licencias.
 * Aplica a bases que ya corrieron 000300 antes de vaciar el campo histórico.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('Software_Licenciado')) {
            return;
        }
        if (! Schema::hasColumn('Software_Licenciado', 'Software_Clave')) {
            return;
        }

        DB::table('Software_Licenciado')
            ->whereNotNull('Software_Clave')
            ->where('Software_Clave', '!=', '')
            ->update(['Software_Clave' => null]);
    }

    public function down(): void
    {
        // Irreversible a propósito: no restauramos texto plano.
    }
};
