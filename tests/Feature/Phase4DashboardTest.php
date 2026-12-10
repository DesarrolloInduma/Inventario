<?php

namespace Tests\Feature;

use App\Models\Hardware;
use App\Models\Leasing;
use App\Models\Mantenimiento;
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

class Phase4DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_intelligence_metrics_and_charts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->seedHardwareSet();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Activos totales')
            ->assertSee('Asignados')
            ->assertSee('Disponibles')
            ->assertSee('Por ubicación')
            ->assertSee('Antigüedad del parque')
            ->assertSee('Mantenimiento (estado)')
            ->assertSee('Exportar CSV')
            ->assertSee('chartEstado', false)
            ->assertSee('chartAntiguedad', false)
            ->assertDontSee('ValorTotal')
            ->assertDontSee('CanonArrendamiento');
    }

    public function test_dashboard_csv_export_has_counts_without_money(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->seedHardwareSet();

        $response = $this->actingAs($admin)->get(route('dashboard.export'));
        $response->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringContainsString('Activos totales', $csv);
        $this->assertStringContainsString('Asignados', $csv);
        $this->assertStringContainsString('Antiguedad', $csv);
        $this->assertStringContainsString('Ubicacion', $csv);
        $this->assertStringNotContainsString('ValorTotal', $csv);
        $this->assertStringNotContainsString('Canon', $csv);
    }

    public function test_hardware_report_filters_by_activo_and_ubicacion(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$ubiA] = $this->seedHardwareSet();

        $this->actingAs($admin)
            ->get(route('reportes.hardware', ['activo' => '1', 'ubicacion' => $ubiA->UbicacionId]))
            ->assertOk()
            ->assertSee('DASH-A')
            ->assertDontSee('DASH-INACT');
    }

    /**
     * @return array{0: Ubicacion}
     */
    private function seedHardwareSet(): array
    {
        $tipo = Tipo::create(['Nombre' => 'Portátil']);
        $marca = Marca::create(['Nombre' => 'Dell']);
        $modelo = Modelo::create(['Nombre' => 'Latitude', 'MarcaID' => $marca->MarcaID]);
        $propietario = Propietario::create(['Nombre' => 'INDUMA']);
        $proveedor = Proveedor::create(['ProveedorID' => 'PROV-D4', 'Nombre' => 'Prov']);
        $leasing = Leasing::create([
            'Entidad' => 'Lease',
            'Contrato' => 'C-D4',
            'FechaInicio' => now()->subYear()->toDateString(),
            'FechaVencimiento' => now()->addYear()->toDateString(),
        ]);
        $ubiA = Ubicacion::create(['UbicacionNombre' => 'Planta A']);
        $ubiB = Ubicacion::create(['UbicacionNombre' => 'Planta B']);
        UsuarioInv::create([
            'UsuarioInvID' => 'USR-D4',
            'UsuarioInvNombre' => 'Usuario Dash',
            'UsuarioInvArea' => 'TI',
            'UsuarioInvCorreo' => 'dash@induma.com.co',
        ]);
        $proc = \App\Models\Procesador::create(['Nombre' => 'Intel i5']);

        $base = [
            'ProcesadorID' => $proc->ProcesadorID,
            'TipoID' => $tipo->TipoID,
            'ModeloID' => $modelo->ModeloID,
            'PropietarioID' => $propietario->PropietarioID,
            'ProveedorID' => $proveedor->ProveedorID,
            'LeasingID' => $leasing->LeasingID,
            'Hw_Estado' => 'Bueno',
        ];

        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'DASH-A',
            'Hw_Nombre' => 'Equipo A',
            'UsuarioInvID' => 'USR-D4',
            'UbicacionId' => $ubiA->UbicacionId,
            'Activo' => true,
            'Hw_FechaIngresoInventario' => now()->subYears(2)->toDateString(),
            'Hw_FechaEntrega' => now()->subYears(2)->toDateString(),
        ]));

        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'DASH-FREE',
            'Hw_Nombre' => 'Equipo libre',
            'UsuarioInvID' => null,
            'UbicacionId' => $ubiB->UbicacionId,
            'Activo' => true,
            'Hw_FechaEntrega' => now()->subMonths(3)->toDateString(),
        ]));

        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'DASH-INACT',
            'Hw_Nombre' => 'Equipo baja',
            'UsuarioInvID' => 'USR-D4',
            'UbicacionId' => $ubiA->UbicacionId,
            'Activo' => false,
            'Hw_FechaIngresoInventario' => now()->subYears(6)->toDateString(),
        ]));

        Mantenimiento::create([
            'Hw_Serial' => 'DASH-A',
            'mantenimiento_fecha' => now()->subDays(10)->toDateString(),
            'mantenimiento_Realiza' => 'TI',
            'mantenimiento_Recibe' => 'User',
        ]);

        return [$ubiA];
    }
}
