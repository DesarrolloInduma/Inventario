<?php

namespace Tests\Feature;

use App\Models\Cambio_de_Usuario;
use App\Models\Hardware;
use App\Models\Leasing;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Propietario;
use App\Models\Proveedor;
use App\Models\Tipo;
use App\Models\Ubicacion;
use App\Models\User;
use App\Models\UsuarioInv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2TrazabilidadTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_and_ubicacion_changes_create_structured_historial(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@inventario.local']);
        $hw = $this->seedHardware();
        $otraUbi = Ubicacion::create(['UbicacionNombre' => 'Bodega']);

        $this->actingAs($admin)->put(route('hardware.update', $hw->Hw_Serial), [
            'Hw_Serial' => $hw->Hw_Serial,
            'Hw_Nombre' => $hw->Hw_Nombre,
            'TipoID' => $hw->TipoID,
            'ModeloID' => $hw->ModeloID,
            'PropietarioID' => $hw->PropietarioID,
            'ProveedorID' => $hw->ProveedorID,
            'LeasingID' => $hw->LeasingID,
            'UbicacionId' => $otraUbi->UbicacionId,
            'procesador_nombre' => 'Intel Core i7',
            'usuario_id' => 'USR-NEW',
            'usuario_nombre' => 'Nuevo Usuario',
            'usuario_area' => 'TI',
            'usuario_correo' => 'nuevo@induma.com.co',
            'Activo' => 1,
            'motivo_movimiento' => 'Reasignación de área',
        ])->assertRedirect(route('hardware.show', $hw->Hw_Serial));

        $this->assertDatabaseHas('Cambio_de_Usuario', [
            'Hard_Srl' => $hw->Hw_Serial,
            'TipoMovimiento' => 'usuario',
            'Motivo' => 'Reasignación de área',
        ]);
        $this->assertDatabaseHas('Cambio_de_Usuario', [
            'Hard_Srl' => $hw->Hw_Serial,
            'TipoMovimiento' => 'ubicacion',
            'ValorNuevo' => 'Bodega',
        ]);

        $this->actingAs($admin)
            ->get(route('hardware.show', $hw->Hw_Serial))
            ->assertOk()
            ->assertSee('Historial de movimientos')
            ->assertSee('Reasignación de área');
    }

    public function test_qr_etiqueta_and_ficha_hide_admin_dates_for_consulta(): void
    {
        $this->seed();
        $consulta = User::where('email', 'consulta@inventario.local')->firstOrFail();
        $admin = User::where('email', 'admin@inventario.local')->firstOrFail();
        $serial = Hardware::query()->value('Hw_Serial');
        $this->assertNotEmpty($serial);

        $this->actingAs($admin)
            ->get(route('hardware.etiqueta', $serial))
            ->assertOk()
            ->assertSee('data:image/svg+xml', false)
            ->assertSee($serial)
            ->assertDontSee('Fecha de entrega');

        $otro = Hardware::query()->where('Hw_Serial', '!=', $serial)->value('Hw_Serial');
        if ($otro) {
            $this->actingAs($admin)
                ->get(route('hardware.etiquetas', ['seriales' => [$serial, $otro]]))
                ->assertOk()
                ->assertSee($serial)
                ->assertSee($otro)
                ->assertSee('etiqueta(s) en esta hoja');
        }

        $this->actingAs($consulta)
            ->get(route('hardware.ficha', $serial))
            ->assertOk()
            ->assertDontSee('Fecha de entrega')
            ->assertDontSee('Fecha de ingreso')
            ->assertSee('Ficha segura');
    }

    public function test_baja_with_motivo_writes_historial(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $hw = $this->seedHardware();

        $this->actingAs($admin)
            ->delete(route('hardware.destroy', $hw->Hw_Serial), ['motivo' => 'Fin de ciclo'])
            ->assertRedirect(route('hardware.index'));

        $this->assertFalse((bool) $hw->fresh()->Activo);
        $this->assertDatabaseHas('Cambio_de_Usuario', [
            'Hard_Srl' => $hw->Hw_Serial,
            'TipoMovimiento' => 'baja',
            'Motivo' => 'Fin de ciclo',
        ]);
        $this->assertTrue(Cambio_de_Usuario::where('Hard_Srl', $hw->Hw_Serial)->where('TipoMovimiento', 'baja')->exists());
    }

    private function seedHardware(): Hardware
    {
        $tipo = Tipo::create(['Nombre' => 'Portátil']);
        $marca = Marca::create(['Nombre' => 'Dell']);
        $modelo = Modelo::create(['Nombre' => 'Latitude', 'MarcaID' => $marca->MarcaID]);
        $propietario = Propietario::create(['Nombre' => 'INDUMA']);
        $proveedor = Proveedor::create(['ProveedorID' => 'PROV-T2', 'Nombre' => 'Prov']);
        $leasing = Leasing::create([
            'Entidad' => 'Leasing',
            'Contrato' => 'C-T2',
            'FechaInicio' => now()->toDateString(),
            'FechaVencimiento' => now()->addYear()->toDateString(),
        ]);
        $ubicacion = Ubicacion::create(['UbicacionNombre' => 'Sede']);
        UsuarioInv::create([
            'UsuarioInvID' => 'USR-OLD',
            'UsuarioInvNombre' => 'Usuario Viejo',
            'UsuarioInvArea' => 'TI',
            'UsuarioInvCorreo' => 'viejo@induma.com.co',
        ]);
        $proc = \App\Models\Procesador::create(['Nombre' => 'Intel Core i7']);

        return Hardware::create([
            'Hw_Serial' => 'TRAZA-001',
            'Hw_Nombre' => 'Equipo traza',
            'ProcesadorID' => $proc->ProcesadorID,
            'TipoID' => $tipo->TipoID,
            'ModeloID' => $modelo->ModeloID,
            'UsuarioInvID' => 'USR-OLD',
            'PropietarioID' => $propietario->PropietarioID,
            'ProveedorID' => $proveedor->ProveedorID,
            'LeasingID' => $leasing->LeasingID,
            'UbicacionId' => $ubicacion->UbicacionId,
            'Hw_Estado' => 'Bueno',
            'Activo' => true,
            'Hw_FechaEntrega' => '2024-01-20',
            'Hw_FechaIngresoInventario' => '2024-01-15',
        ]);
    }
}