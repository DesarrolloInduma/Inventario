<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('Hardware', 'Hw_FechaFinGarantia')) {
            Schema::table('Hardware', function (Blueprint $table) {
                $table->date('Hw_FechaFinGarantia')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('Hardware', 'Hw_FechaFinGarantia')) {
            Schema::table('Hardware', function (Blueprint $table) {
                $table->dropColumn('Hw_FechaFinGarantia');
            });
        }
    }
};
