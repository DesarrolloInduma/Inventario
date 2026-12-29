<?php

namespace Tests\Feature;

use App\Models\AlertaNotificacion;
use App\Models\Hardware;
use App\Models\Leasing;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Mantenimiento;
use App\Models\Observaciones;
use App\Models\Propietario;
use App\Models\Proveedor;
use App\Models\Tipo;
use App\Models\Ubicacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HardwareForceDeleteTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'Clave-Prueba-123';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hardware.bulk_delete_password' => self::CLAVE]);
    }

    public function test_consulta_cannot_force_delete(): void
    {
        $consulta = User::factory()->create(['role' => 'consulta', 'email' => 'c@induma.com.co']);
        $hw = $this->seedHardware('DEL-403');

        $this->actingAs($consulta)
            ->delete(route('hardware.force-destroy', $hw->Hw_Serial), [
                'confirm_serial' => $hw->Hw_Serial,
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('Hardware', ['Hw_Serial' => 'DEL-403']);
    }

    public function test_wrong_serial_confirmation_does_not_delete(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'a@induma.com.co']);
        $hw = $this->seedHardware('DEL-WRONG');

        $this->actingAs($admin)
            ->from(route('hardware.show', $hw->Hw_Serial))
            ->delete(route('hardware.force-destroy', $hw->Hw_Serial), [
                'confirm_serial' => 'OTRO-SERIAL',
                'motivo' => 'Prueba',
            ])
            ->assertRedirect(route('hardware.show', $hw->Hw_Serial))
            ->assertSessionHasErrors('confirm_serial');

        $this->assertDatabaseHas('Hardware', ['Hw_Serial' => 'DEL-WRONG']);
    }

    public function test_admin_can_force_delete_hardware_and_related_rows(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'a@induma.com.co']);
        $hw = $this->seedHardware('DEL-OK');

        Observaciones::create([
            'Hw_Serial' => $hw->Hw_Serial,
            'Observacion_Detalle' => 'Nota a borrar',
            'Observacion_Fecha' => now()->toDateString(),
        ]);

        Mantenimiento::create([
            'Hw_Serial' => $hw->Hw_Serial,
            'tipo' => 'correctivo',
            'estado' => 'programado',
            'fecha_programada' => now()->addDays(5)->toDateString(),
            'mantenimiento_fecha' => now()->toDateString(),
        ]);

        AlertaNotificacion::create([
            'dedupe_key' => hash('sha256', 'del-ok'),
            'tipo' => 'sin_responsable',
            'activo_serial' => $hw->Hw_Serial,
            'umbral' => '30',
            'destinatario' => 'practicante.infra@induma.com.co',
            'canal' => 'email',
            'estado' => 'enviado',
            'intentos' => 1,
            'notificado_at' => now(),
        ]);

        $this->actingAs($admin)
            ->delete(route('hardware.force-destroy', $hw->Hw_Serial), [
                'confirm_serial' => 'DEL-OK',
                'motivo' => 'Equipo desactualizado',
            ])
            ->assertRedirect(route('hardware.index'));

        $this->assertDatabaseMissing('Hardware', ['Hw_Serial' => 'DEL-OK']);
        $this->assertDatabaseMissing('Observaciones', ['Hw_Serial' => 'DEL-OK']);
        $this->assertDatabaseMissing('Mantenimiento', ['Hw_Serial' => 'DEL-OK']);
        $this->assertDatabaseMissing('alerta_notificaciones', ['activo_serial' => 'DEL-OK']);
        $this->assertDatabaseHas('Auditoria', [
            'Hw_Nombre' => 'Equipo borrar',
        ]);
        $this->assertTrue(
            \App\Models\Auditoria::query()
                ->where('Observaciones', 'like', '%eliminación permanente%')
                ->where('Observaciones', 'like', '%DEL-OK%')
                ->exists()
        );
    }

    public function test_baja_soft_delete_still_works(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'a@induma.com.co']);
        $hw = $this->seedHardware('DEL-BAJA');

        $this->actingAs($admin)
            ->delete(route('hardware.destroy', $hw->Hw_Serial), ['motivo' => 'Fin ciclo'])
            ->assertRedirect(route('hardware.index'));

        $this->assertDatabaseHas('Hardware', [
            'Hw_Serial' => 'DEL-BAJA',
            'Activo' => false,
        ]);
    }

    public function test_show_page_has_force_delete_controls_for_admin_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'a@induma.com.co']);
        $consulta = User::factory()->create(['role' => 'consulta', 'email' => 'c@induma.com.co']);
        $hw = $this->seedHardware('DEL-UI');

        $this->actingAs($admin)
            ->get(route('hardware.show', $hw->Hw_Serial))
            ->assertOk()
            ->assertSee('Eliminar definitivamente', false)
            ->assertSee('confirm_serial', false);

        $this->actingAs($consulta)
            ->get(route('hardware.show', $hw->Hw_Serial))
            ->assertOk()
            ->assertDontSee('Eliminar definitivamente', false);
    }

    public function test_admin_can_bulk_force_delete_selected_hardware(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'a@induma.com.co']);
        $this->seedHardware('BULK-1');
        $this->seedHardware('BULK-2');
        $this->seedHardware('BULK-KEEP');

        $this->actingAs($admin)
            ->from(route('hardware.index'))
            ->delete(route('hardware.force-destroy-bulk'), [
                'seriales' => ['BULK-1', 'BULK-2'],
                'bulk_password' => self::CLAVE,
                'motivo' => 'Limpieza masiva',
            ])
            ->assertRedirect(route('hardware.index'));

        $this->assertDatabaseMissing('Hardware', ['Hw_Serial' => 'BULK-1']);
        $this->assertDatabaseMissing('Hardware', ['Hw_Serial' => 'BULK-2']);
        $this->assertDatabaseHas('Hardware', ['Hw_Serial' => 'BULK-KEEP']);

        $this->actingAs($admin)
            ->get(route('auditorias.index'))
            ->assertOk()
            ->assertSee('Sin equipo vinculado');
    }

    public function test_bulk_force_delete_requires_special_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'a@induma.com.co']);
        $this->seedHardware('BULK-NO');

        $this->actingAs($admin)
            ->from(route('hardware.index'))
            ->delete(route('hardware.force-destroy-bulk'), [
                'seriales' => ['BULK-NO'],
                'bulk_password' => 'ELIMINAR',
            ])
            ->assertRedirect(route('hardware.index'))
            ->assertSessionHasErrors('bulk_password')
            ->assertSessionMissing('_old_input.bulk_password');

        $this->actingAs($admin)
            ->from(route('hardware.index'))
            ->delete(route('hardware.force-destroy-bulk'), [
                'seriales' => [],
                'bulk_password' => self::CLAVE,
            ])
            ->assertSessionHasErrors('seriales')
            ->assertSessionMissing('_old_input.bulk_password');

        $this->assertDatabaseHas('Hardware', ['Hw_Serial' => 'BULK-NO']);
    }

    public function test_bulk_force_delete_is_disabled_without_configured_password(): void
    {
        config(['hardware.bulk_delete_password' => '']);
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'a@induma.com.co']);
        $this->seedHardware('BULK-OFF');

        $this->actingAs($admin)
            ->get(route('hardware.index'))
            ->assertOk()
            ->assertDontSee('Confirmar borrado', false);

        $this->actingAs($admin)
            ->from(route('hardware.index'))
            ->delete(route('hardware.force-destroy-bulk'), [
                'seriales' => ['BULK-OFF'],
                'bulk_password' => 'cualquiera',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseHas('Hardware', ['Hw_Serial' => 'BULK-OFF']);
    }

    public function test_bulk_force_delete_locks_after_failed_attempts(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'a@induma.com.co']);
        $this->seedHardware('BULK-LOCK');

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($admin)->delete(route('hardware.force-destroy-bulk'), [
                'seriales' => ['BULK-LOCK'],
                'bulk_password' => 'incorrecta',
            ])->assertSessionHasErrors('bulk_password');
        }

        $this->actingAs($admin)->delete(route('hardware.force-destroy-bulk'), [
            'seriales' => ['BULK-LOCK'],
            'bulk_password' => self::CLAVE,
        ])->assertSessionHasErrors('bulk_password');

        $this->assertDatabaseHas('Hardware', ['Hw_Serial' => 'BULK-LOCK']);
    }

    public function test_consulta_cannot_bulk_force_delete(): void
    {
        $consulta = User::factory()->create(['role' => 'consulta', 'email' => 'c@induma.com.co']);
        $this->seedHardware('BULK-CONSULTA');

        $this->actingAs($consulta)
            ->delete(route('hardware.force-destroy-bulk'), [
                'seriales' => ['BULK-CONSULTA'],
                'bulk_password' => self::CLAVE,
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('Hardware', ['Hw_Serial' => 'BULK-CONSULTA']);
    }

    public function test_bulk_force_delete_returns_to_first_page_keeping_search(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'a@induma.com.co']);
        $this->seedHardware('BULK-PAGE');

        $this->actingAs($admin)
            ->from(route('hardware.index', ['q' => 'BULK', 'page' => 2]))
            ->delete(route('hardware.force-destroy-bulk'), [
                'seriales' => ['BULK-PAGE'],
                'bulk_password' => self::CLAVE,
            ])
            ->assertRedirect(route('hardware.index', ['q' => 'BULK']));
    }

    public function test_index_shows_bulk_delete_button_for_admin_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'a@induma.com.co']);
        $consulta = User::factory()->create(['role' => 'consulta', 'email' => 'c@induma.com.co']);
        $this->seedHardware('BULK-UI');

        $this->actingAs($admin)
            ->get(route('hardware.index'))
            ->assertOk()
            ->assertSee(route('hardware.force-destroy-bulk'), false)
            ->assertSee('Confirmar borrado', false)
            ->assertSee('Contraseña especial')
            ->assertDontSee(self::CLAVE);

        $this->actingAs($consulta)
            ->get(route('hardware.index'))
            ->assertOk()
            ->assertDontSee('Confirmar borrado', false);
    }

    private function seedHardware(string $serial): Hardware
    {
        $tipo = Tipo::create(['Nombre' => 'Portátil']);
        $marca = Marca::create(['Nombre' => 'Dell']);
        $modelo = Modelo::create(['Nombre' => 'Latitude', 'MarcaID' => $marca->MarcaID]);
        $propietario = Propietario::create(['Nombre' => 'INDUMA']);
        $proveedor = Proveedor::create(['ProveedorID' => 'PROV-'.$serial, 'Nombre' => 'Prov']);
        $leasing = Leasing::create([
            'Entidad' => 'Leasing',
            'Contrato' => 'C-'.$serial,
            'FechaInicio' => now()->toDateString(),
            'FechaVencimiento' => now()->addYear()->toDateString(),
        ]);
        $ubicacion = Ubicacion::create(['UbicacionNombre' => 'Sede '.$serial]);
        $proc = \App\Models\Procesador::create(['Nombre' => 'i5 '.$serial]);

        return Hardware::create([
            'Hw_Serial' => $serial,
            'Hw_Nombre' => 'Equipo borrar',
            'ProcesadorID' => $proc->ProcesadorID,
            'TipoID' => $tipo->TipoID,
            'ModeloID' => $modelo->ModeloID,
            'PropietarioID' => $propietario->PropietarioID,
            'ProveedorID' => $proveedor->ProveedorID,
            'LeasingID' => $leasing->LeasingID,
            'UbicacionId' => $ubicacion->UbicacionId,
            'Hw_Estado' => 'Bueno',
            'Activo' => true,
        ]);
    }
}
