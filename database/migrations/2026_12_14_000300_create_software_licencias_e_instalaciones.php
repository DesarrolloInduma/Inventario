<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('software_licencias')) {
            Schema::create('software_licencias', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('software_id');
                $table->string('version', 50)->nullable();
                $table->string('tipo_licencia', 50)->nullable();
                $table->date('fecha_inicio')->nullable();
                $table->date('fecha_vencimiento')->nullable();
                $table->unsignedInteger('puestos_autorizados')->nullable();
                $table->string('proveedor', 120)->nullable();
                $table->string('observaciones', 300)->nullable();
                $table->text('clave')->nullable();
                $table->string('documento_path', 255)->nullable();
                $table->string('documento_nombre', 255)->nullable();
                $table->string('documento_mime', 120)->nullable();
                $table->unsignedInteger('documento_tamanio')->nullable();
                $table->timestamps();

                $table->foreign('software_id')
                    ->references('Software_Id')
                    ->on('Software_Licenciado')
                    ->cascadeOnDelete();
                $table->index(['fecha_vencimiento']);
            });
        }

        if (! Schema::hasTable('software_instalaciones')) {
            Schema::create('software_instalaciones', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('software_id');
                $table->unsignedInteger('licencia_id')->nullable();
                $table->string('Hw_Serial', 50)->nullable();
                $table->string('UsuarioInvID', 30)->nullable();
                $table->string('notas', 300)->nullable();
                $table->timestamps();

                $table->foreign('software_id')
                    ->references('Software_Id')
                    ->on('Software_Licenciado')
                    ->cascadeOnDelete();
                $table->foreign('licencia_id')
                    ->references('id')
                    ->on('software_licencias')
                    ->nullOnDelete();
                $table->foreign('Hw_Serial')
                    ->references('Hw_Serial')
                    ->on('Hardware')
                    ->nullOnDelete();
                $table->index(['software_id', 'licencia_id']);
            });
        }

        $this->backfill();
    }

    private function backfill(): void
    {
        if (! Schema::hasTable('Software_Licenciado')) {
            return;
        }

        $yaMigrados = DB::table('software_licencias')->pluck('software_id')->all();

        $rows = DB::table('Software_Licenciado')->orderBy('Software_Id')->get();
        foreach ($rows as $row) {
            if (in_array((int) $row->Software_Id, array_map('intval', $yaMigrados), true)) {
                continue;
            }

            $clave = $row->Software_Clave ?? null;
            $claveCifrada = null;
            if (is_string($clave) && trim($clave) !== '') {
                $claveCifrada = Crypt::encryptString(trim($clave));
            }

            $licenciaId = DB::table('software_licencias')->insertGetId([
                'software_id' => $row->Software_Id,
                'version' => $row->Software_Version,
                'tipo_licencia' => $row->Software_Tip_Licenciamiento,
                'fecha_inicio' => null,
                'fecha_vencimiento' => null,
                'puestos_autorizados' => $row->Software_Cantidad,
                'proveedor' => null,
                'observaciones' => 'Migrado desde registro histórico de software licenciado.',
                'clave' => $claveCifrada,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // No dejar claves en texto plano en la columna histórica.
            if (Schema::hasColumn('Software_Licenciado', 'Software_Clave')) {
                DB::table('Software_Licenciado')
                    ->where('Software_Id', $row->Software_Id)
                    ->update(['Software_Clave' => null]);
            }

            if (Schema::hasTable('Hard_Soft')) {
                $asignaciones = DB::table('Hard_Soft')
                    ->where('Software_Id', $row->Software_Id)
                    ->get();
                foreach ($asignaciones as $asig) {
                    $exists = DB::table('software_instalaciones')
                        ->where('software_id', $row->Software_Id)
                        ->where('licencia_id', $licenciaId)
                        ->where('Hw_Serial', $asig->Hw_Serial)
                        ->exists();
                    if ($exists) {
                        continue;
                    }
                    DB::table('software_instalaciones')->insert([
                        'software_id' => $row->Software_Id,
                        'licencia_id' => $licenciaId,
                        'Hw_Serial' => $asig->Hw_Serial,
                        'UsuarioInvID' => null,
                        'notas' => 'Migrado desde Hard_Soft.',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('software_instalaciones');
        Schema::dropIfExists('software_licencias');
    }
};
