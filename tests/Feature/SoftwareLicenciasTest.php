<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Hardware;
use App\Models\Leasing;
use App\Models\Modelo;
use App\Models\Propietario;
use App\Models\Proveedor;
use App\Models\Software_Licenciado;
use App\Models\SoftwareInstalacion;
use App\Models\SoftwareLicencia;
use App\Models\Tipo;
use App\Models\Tipo_Software;
use App\Models\Ubicacion;
use App\Models\User;
use App\Services\AlertasInventario;
use App\Services\SoftwareLicenciaEstado;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SoftwareLicenciasTest extends TestCase
{
    use RefreshDatabase;

    public function test_clave_se_cifra_en_base_y_nunca_sale_en_index_ni_show_sin_revelar(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$software] = $this->seedSoftware();

        $this->actingAs($admin)->post(route('softlic.licencias.store', $software->Software_Id), [
            'version' => '1.0',
            'tipo_licencia' => 'Volumen',
            'fecha_inicio' => '2026-01-01',
            'fecha_vencimiento' => '2027-01-01',
            'puestos_autorizados' => 2,
            'clave' => 'SECRET-KEY-XYZ',
        ])->assertRedirect(route('softlic.show', $software->Software_Id));

        $raw = DB::table('software_licencias')->where('software_id', $software->Software_Id)->value('clave');
        $this->assertNotNull($raw);
        $this->assertNotSame('SECRET-KEY-XYZ', $raw);
        $this->assertSame('SECRET-KEY-XYZ', Crypt::decryptString($raw));

        $this->actingAs($admin)
            ->get(route('softlic.index'))
            ->assertOk()
            ->assertDontSee('SECRET-KEY-XYZ');

        $this->actingAs($admin)
            ->get(route('softlic.show', $software->Software_Id))
            ->assertOk()
            ->assertDontSee('SECRET-KEY-XYZ')
            ->assertSee('Mostrar clave');
    }

    public function test_revelar_clave_admin_audita_y_consulta_recibe_403(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'a@induma.com.co']);
        $consulta = User::factory()->create(['role' => 'consulta', 'email' => 'c@induma.com.co']);
        [$software, $licencia] = $this->seedSoftwareConLicencia(['clave' => 'VISIBLE-ONLY-ONCE']);

        $this->actingAs($consulta)
            ->post(route('softlic.licencias.revelar', [$software->Software_Id, $licencia->id]))
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('softlic.licencias.revelar', [$software->Software_Id, $licencia->id]))
            ->assertRedirect(route('softlic.show', $software->Software_Id));

        $this->assertTrue(
            Auditoria::query()
                ->where('Observaciones', 'like', '%mostrar clave licencia%')
                ->exists()
        );

        $this->actingAs($admin)
            ->followingRedirects()
            ->post(route('softlic.licencias.revelar', [$software->Software_Id, $licencia->id]))
            ->assertOk()
            ->assertSee('VISIBLE-ONLY-ONCE');
    }

    public function test_consulta_no_puede_crear_licencia_ni_ver_documento(): void
    {
        $consulta = User::factory()->create(['role' => 'consulta']);
        [$software, $licencia] = $this->seedSoftwareConLicencia();

        $this->actingAs($consulta)
            ->post(route('softlic.licencias.store', $software->Software_Id), [
                'version' => '2',
                'clave' => 'NOPE',
            ])
            ->assertForbidden();

        $this->actingAs($consulta)
            ->get(route('softlic.licencias.documento', [$software->Software_Id, $licencia->id]))
            ->assertForbidden();
    }

    public function test_estados_vigente_por_vencer_vencida_perpetua_y_vence_hoy(): void
    {
        $svc = app(SoftwareLicenciaEstado::class);
        $hoy = Carbon::parse('2026-06-15', 'America/Bogota')->startOfDay();

        $perpetua = new SoftwareLicencia(['fecha_vencimiento' => null]);
        $this->assertSame('perpetua', $svc->estado($perpetua, $hoy));

        $vigente = new SoftwareLicencia(['fecha_vencimiento' => '2026-08-01']);
        $this->assertSame('vigente', $svc->estado($vigente, $hoy));

        $porVencer = new SoftwareLicencia(['fecha_vencimiento' => '2026-06-25']);
        $this->assertSame('por_vencer', $svc->estado($porVencer, $hoy));

        $venceHoy = new SoftwareLicencia(['fecha_vencimiento' => '2026-06-15']);
        $this->assertSame('por_vencer', $svc->estado($venceHoy, $hoy));
        $this->assertSame(0, $svc->diasRestantes($venceHoy, $hoy));

        $vencida = new SoftwareLicencia(['fecha_vencimiento' => '2026-06-14']);
        $this->assertSame('vencida', $svc->estado($vencida, $hoy));
    }

    public function test_exceso_puestos_y_sin_asignar(): void
    {
        [, $licencia] = $this->seedSoftwareConLicencia(['puestos_autorizados' => 1]);

        $this->assertTrue($licencia->fresh()->sinInstalaciones());
        $this->assertFalse($licencia->fresh()->enExceso());

        SoftwareInstalacion::create([
            'software_id' => $licencia->software_id,
            'licencia_id' => $licencia->id,
            'notas' => 'uno',
        ]);
        SoftwareInstalacion::create([
            'software_id' => $licencia->software_id,
            'licencia_id' => $licencia->id,
            'notas' => 'dos',
        ]);

        $licencia = $licencia->fresh(['instalaciones']);
        $this->assertFalse($licencia->sinInstalaciones());
        $this->assertTrue($licencia->enExceso());
    }

    public function test_alertas_licencia_vencimiento_exceso_y_dedupe_por_licencia_id(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'boss@induma.com.co']);
        $hoy = now('America/Bogota')->startOfDay();

        [$software, $licencia] = $this->seedSoftwareConLicencia([
            'fecha_vencimiento' => $hoy->copy()->addDays(5)->toDateString(),
            'puestos_autorizados' => 1,
        ]);

        SoftwareInstalacion::create([
            'software_id' => $software->Software_Id,
            'licencia_id' => $licencia->id,
        ]);
        SoftwareInstalacion::create([
            'software_id' => $software->Software_Id,
            'licencia_id' => $licencia->id,
        ]);
        SoftwareInstalacion::create([
            'software_id' => $software->Software_Id,
            'licencia_id' => null,
            'notas' => 'sin licencia',
        ]);

        $alertas = app(AlertasInventario::class);
        $items = $alertas->items($hoy);
        $tipos = $items->pluck('tipo')->all();

        $this->assertContains('licencia_vencimiento', $tipos);
        $this->assertContains('licencia_exceso', $tipos);
        $this->assertContains('licencia_sin_relacion', $tipos);

        $this->actingAs($admin)
            ->get(route('alertas.index', ['tipo' => 'licencia']))
            ->assertOk()
            ->assertSee('Licencia por vencer')
            ->assertSee('Exceso de puestos');

        config(['mail.default' => 'array']);
        $r1 = $alertas->notificarAdmins(force: false);
        $this->assertGreaterThan(0, $r1['sent'] + $r1['omitted'] + $r1['failed']);
        $r2 = $alertas->notificarAdmins(force: false);
        $this->assertSame(0, $r2['sent']);
        $this->assertGreaterThan(0, $r2['omitted']);
    }

    public function test_no_borra_licencia_con_instalaciones_y_renovacion_conserva_historial(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$software, $licencia] = $this->seedSoftwareConLicencia();

        SoftwareInstalacion::create([
            'software_id' => $software->Software_Id,
            'licencia_id' => $licencia->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('softlic.licencias.destroy', [$software->Software_Id, $licencia->id]))
            ->assertRedirect();

        $this->assertDatabaseHas('software_licencias', ['id' => $licencia->id]);

        $this->actingAs($admin)->post(route('softlic.licencias.store', $software->Software_Id), [
            'version' => '2.0',
            'fecha_vencimiento' => '2028-01-01',
            'clave' => 'NEW-KEY',
        ])->assertRedirect();

        $this->assertSame(2, SoftwareLicencia::where('software_id', $software->Software_Id)->count());
    }

    public function test_documento_invalido_y_producto_sin_campo_clave(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        [$software] = $this->seedSoftware();

        $this->actingAs($admin)
            ->get(route('softlic.create'))
            ->assertOk()
            ->assertDontSee('name="Software_Clave"', false);

        $this->actingAs($admin)->post(route('softlic.licencias.store', $software->Software_Id), [
            'version' => '1',
            'documento' => UploadedFile::fake()->create('clave.txt', 10, 'text/plain'),
        ])->assertSessionHasErrors('documento');
    }

    public function test_migracion_backfill_cifra_clave_historica(): void
    {
        $tipo = Tipo_Software::create(['Soft_Tipo_Nombre' => 'SO']);
        $id = DB::table('Software_Licenciado')->insertGetId([
            'Soft_Tipo_Id' => $tipo->Soft_Tipo_Id,
            'Software_Nombre' => 'Legacy Soft',
            'Software_Clave' => 'LEGACY-PLAIN',
            'Software_Cantidad' => 3,
            'Software_Version' => '9',
            'Software_Tip_Licenciamiento' => 'OEM',
        ]);

        // Simula re-ejecución del backfill sobre un producto sin licencia aún.
        DB::table('software_licencias')->where('software_id', $id)->delete();

        $migration = require database_path('migrations/2026_12_14_000300_create_software_licencias_e_instalaciones.php');
        $migration->up();

        $raw = DB::table('software_licencias')->where('software_id', $id)->value('clave');
        $this->assertNotNull($raw);
        $this->assertSame('LEGACY-PLAIN', Crypt::decryptString($raw));
        $this->assertNull(DB::table('Software_Licenciado')->where('Software_Id', $id)->value('Software_Clave'));
    }

    public function test_migracion_limpia_claves_planas_restantes(): void
    {
        $tipo = Tipo_Software::create(['Soft_Tipo_Nombre' => 'Util']);
        $id = DB::table('Software_Licenciado')->insertGetId([
            'Soft_Tipo_Id' => $tipo->Soft_Tipo_Id,
            'Software_Nombre' => 'Con clave plana residual',
            'Software_Clave' => 'PLAIN-LEFT-OVER',
            'Software_Cantidad' => 1,
            'Software_Version' => '1',
            'Software_Tip_Licenciamiento' => 'OEM',
        ]);

        // Simula producto ya backfilleado pero con columna histórica aún llena.
        DB::table('software_licencias')->insert([
            'software_id' => $id,
            'clave' => Crypt::encryptString('PLAIN-LEFT-OVER'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_14_000310_clear_plaintext_software_clave.php');
        $migration->up();

        $this->assertNull(DB::table('Software_Licenciado')->where('Software_Id', $id)->value('Software_Clave'));
        $this->assertSame(
            'PLAIN-LEFT-OVER',
            Crypt::decryptString(DB::table('software_licencias')->where('software_id', $id)->value('clave'))
        );
    }

    public function test_dashboard_muestra_metricas_de_licencias(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $hoy = now('America/Bogota')->startOfDay();
        $this->seedSoftwareConLicencia([
            'fecha_vencimiento' => $hoy->copy()->addDays(5)->toDateString(),
            'puestos_autorizados' => 0,
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Por vencer')
            ->assertSee('Vencidas')
            ->assertSee('Excesos');
    }

    public function test_hardware_y_acta_no_exponen_clave(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$software] = $this->seedSoftware();
        $software->update(['Software_Clave' => 'SHOULD-NOT-SHOW']);
        $hw = $this->seedHardware();
        $software->hardwares()->attach($hw->Hw_Serial);

        $this->actingAs($admin)
            ->get(route('hardware.show', $hw->Hw_Serial))
            ->assertOk()
            ->assertSee($software->Software_Nombre)
            ->assertDontSee('SHOULD-NOT-SHOW');

        $this->actingAs($admin)
            ->get(route('hardware.delivery-act', $hw->Hw_Serial))
            ->assertOk()
            ->assertDontSee('SHOULD-NOT-SHOW');
    }

    /**
     * @return array{0: Software_Licenciado}
     */
    private function seedSoftware(): array
    {
        $tipo = Tipo_Software::create(['Soft_Tipo_Nombre' => 'Ofimática']);
        $software = Software_Licenciado::create([
            'Soft_Tipo_Id' => $tipo->Soft_Tipo_Id,
            'Software_Nombre' => 'Office Suite Test',
            'Software_Version' => '2024',
            'Software_Tip_Licenciamiento' => 'Volumen',
            'Software_Cantidad' => 5,
        ]);

        return [$software];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{0: Software_Licenciado, 1: SoftwareLicencia}
     */
    private function seedSoftwareConLicencia(array $overrides = []): array
    {
        [$software] = $this->seedSoftware();
        $licencia = SoftwareLicencia::create(array_merge([
            'software_id' => $software->Software_Id,
            'version' => '2024',
            'tipo_licencia' => 'Volumen',
            'fecha_inicio' => '2026-01-01',
            'fecha_vencimiento' => '2027-06-01',
            'puestos_autorizados' => 5,
            'clave' => 'SEED-KEY',
        ], $overrides));

        return [$software, $licencia];
    }

    private function seedHardware(): Hardware
    {
        $tipo = Tipo::create(['Nombre' => 'Portátil']);
        $modelo = Modelo::create(['Nombre' => 'X1']);
        $propietario = Propietario::create(['Nombre' => 'Induma']);
        $proveedor = Proveedor::create(['ProveedorID' => 'P1', 'Nombre' => 'Prov']);
        $leasing = Leasing::create([
            'Entidad' => 'Local',
            'Contrato' => 'C-1',
            'FechaInicio' => now()->toDateString(),
            'FechaVencimiento' => now()->addYear()->toDateString(),
        ]);
        $ubicacion = Ubicacion::create(['UbicacionNombre' => 'Sede']);

        return Hardware::create([
            'Hw_Serial' => 'LIC-HW-001',
            'Hw_Nombre' => 'Equipo lic',
            'TipoID' => $tipo->TipoID,
            'ModeloID' => $modelo->ModeloID,
            'PropietarioID' => $propietario->PropietarioID,
            'ProveedorID' => $proveedor->ProveedorID,
            'LeasingID' => $leasing->LeasingID,
            'UbicacionId' => $ubicacion->UbicacionId,
            'Activo' => true,
        ]);
    }
}
