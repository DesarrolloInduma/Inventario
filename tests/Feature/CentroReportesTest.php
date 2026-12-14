<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Cambio_de_Usuario;
use App\Models\Hardware;
use App\Models\Leasing;
use App\Models\Mantenimiento;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Propietario;
use App\Models\Proveedor;
use App\Models\Software_Licenciado;
use App\Models\SoftwareLicencia;
use App\Models\Tipo;
use App\Models\Tipo_Software;
use App\Models\Ubicacion;
use App\Models\User;
use App\Models\UsuarioInv;
use App\Services\HardwareHistorial;
use App\Services\Reportes\ReportCenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CentroReportesTest extends TestCase
{
    use RefreshDatabase;

    public function test_consulta_recibe_403_en_bitacora_auditoria_html(): void
    {
        $consulta = User::factory()->create(['role' => 'consulta', 'email' => 'c@induma.com.co']);
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'a@induma.com.co']);

        $this->actingAs($consulta)->get(route('reportes.auditoria'))->assertForbidden();

        $this->actingAs($admin)
            ->get(route('reportes.auditoria'))
            ->assertOk()
            ->assertSee('Bitácora de auditoría')
            ->assertSee('No es el módulo de auditoría física');
    }

    /**
     * @dataProvider reportesPermitidosConsulta
     */
    public function test_pdf_consulta_permitidos_responden_pdf(string $reporte): void
    {
        $this->seedMinimo();
        $consulta = User::factory()->create(['role' => 'consulta']);

        $this->actingAs($consulta)
            ->get(route('reportes.pdf', $reporte))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public static function reportesPermitidosConsulta(): array
    {
        return [
            ['inventario'],
            ['computadores'],
            ['impresoras'],
            ['camaras'],
            ['software'],
            ['mantenimientos'],
            ['garantias'],
            ['resumen'],
        ];
    }

    /**
     * @dataProvider reportesSoloAdmin
     */
    public function test_pdf_admin_only_y_consulta_403(string $reporte): void
    {
        $this->seedMinimo();
        $consulta = User::factory()->create(['role' => 'consulta']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($consulta)->get(route('reportes.pdf', $reporte))->assertForbidden();
        $this->actingAs($admin)
            ->get(route('reportes.pdf', $reporte))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public static function reportesSoloAdmin(): array
    {
        return [
            ['movimientos'],
            ['bajas'],
        ];
    }

    public function test_filtro_invalido_y_valido(): void
    {
        $this->seedMinimo();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('reportes.index'))
            ->get(route('reportes.pdf', ['reporte' => 'inventario', 'estado' => 'no-existe']))
            ->assertRedirect()
            ->assertSessionHasErrors('estado');

        $this->actingAs($admin)
            ->get(route('reportes.pdf', ['reporte' => 'inventario', 'estado' => 'activo']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_builders_consulta_sin_fechas_claves_ni_diagnostico_reservado(): void
    {
        $this->seedMinimo();
        $hw = Hardware::query()->where('Hw_Serial', 'REP-PC-1')->first();
        $hw->update([
            'Hw_FechaEntrega' => '2024-01-15',
            'Hw_FechaIngresoInventario' => '2023-06-01',
        ]);

        SoftwareLicencia::create([
            'software_id' => Software_Licenciado::first()->Software_Id,
            'version' => '1',
            'clave' => 'SUPER-SECRET-KEY',
            'fecha_vencimiento' => now()->addDays(10)->toDateString(),
        ]);

        Mantenimiento::create([
            'Hw_Serial' => $hw->Hw_Serial,
            'tipo' => 'correctivo',
            'estado' => 'completado',
            'mantenimiento_fecha' => now()->toDateString(),
            'diagnostico' => 'DIAGNOSTICO-RESERVADO-XYZ',
            'diagnostico_reservado' => true,
        ]);

        $consulta = User::factory()->create(['role' => 'consulta']);
        $center = app(ReportCenter::class);

        $inv = $center->build('inventario', config('reportes.catalogo.inventario'), [], $consulta);
        $this->assertNotContains('F. entrega', $inv->headers);
        $this->assertNotContains('F. ingreso', $inv->headers);
        $flat = collect($inv->rows)->flatten()->implode('|');
        $this->assertStringNotContainsString('15/01/2024', $flat);
        $this->assertStringNotContainsString('01/06/2023', $flat);

        $soft = $center->build('software', config('reportes.catalogo.software'), [], $consulta);
        $this->assertNotContains('Clave', $soft->headers);
        $this->assertStringNotContainsString('SUPER-SECRET-KEY', collect($soft->rows)->flatten()->implode('|'));

        $mant = $center->build('mantenimientos', config('reportes.catalogo.mantenimientos'), [], $consulta);
        $this->assertNotContains('Diagnóstico', $mant->headers);
        $this->assertStringNotContainsString('DIAGNOSTICO-RESERVADO-XYZ', collect($mant->rows)->flatten()->implode('|'));

        $this->actingAs($consulta)->get(route('reportes.pdf', 'inventario'))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($consulta)->get(route('reportes.pdf', 'software'))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($consulta)->get(route('reportes.pdf', 'mantenimientos'))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_resumen_consulta_sin_antiguedad_por_fechas_restringidas(): void
    {
        $this->seedMinimo();
        Hardware::first()->update([
            'Hw_FechaEntrega' => '2020-01-01',
            'Hw_FechaIngresoInventario' => '2019-01-01',
        ]);

        $consulta = User::factory()->create(['role' => 'consulta']);
        $admin = User::factory()->create(['role' => 'admin']);
        $center = app(ReportCenter::class);

        $resConsulta = $center->build('resumen', config('reportes.catalogo.resumen'), [], $consulta);
        $titulosConsulta = collect($resConsulta->sections)->pluck('titulo')->implode('|');
        $this->assertStringNotContainsString('Antigüedad', $titulosConsulta);

        $resAdmin = $center->build('resumen', config('reportes.catalogo.resumen'), [], $admin);
        $titulosAdmin = collect($resAdmin->sections)->pluck('titulo')->implode('|');
        $this->assertStringContainsString('Antigüedad del parque', $titulosAdmin);

        $this->actingAs($consulta)->get(route('reportes.pdf', 'resumen'))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($admin)->get(route('reportes.pdf', 'resumen'))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_truncado_por_limite_y_bitacora_sin_contenido_sensible(): void
    {
        config(['reportes.max_rows' => 1]);
        $this->seedMinimo();
        $this->seedExtraHardware('EXTRA-001');
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'boss@induma.com.co']);
        $center = app(ReportCenter::class);

        $result = $center->build('inventario', config('reportes.catalogo.inventario'), ['estado' => 'activo'], $admin);
        $this->assertTrue($result->truncated);
        $this->assertSame(1, count($result->rows));
        $this->assertGreaterThan(1, $result->totalMatched);

        $this->actingAs($admin)
            ->get(route('reportes.pdf', ['reporte' => 'inventario', 'estado' => 'activo']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $obs = Auditoria::query()
            ->where('Observaciones', 'like', '%generación reporte PDF inventario%')
            ->orderByDesc('id')
            ->value('Observaciones');

        $this->assertNotNull($obs);
        $this->assertStringContainsString('filtros=', (string) $obs);
        $this->assertStringContainsString('estado=activo', (string) $obs);
        $this->assertStringNotContainsString('SUPER-SECRET', (string) $obs);
        $this->assertStringNotContainsString('DIAGNOSTICO', (string) $obs);
    }

    public function test_csv_dashboard_e_hardware_intactos(): void
    {
        $this->seedMinimo();
        $admin = User::factory()->create(['role' => 'admin']);

        $csv = $this->actingAs($admin)->get(route('dashboard.export'));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));
        $body = $csv->streamedContent();
        $this->assertStringContainsString('Activos totales', $body);
        $this->assertStringNotContainsString('ValorTotal', $body);

        $hwCsv = $this->actingAs($admin)->get(route('reportes.hardware.csv'));
        $hwCsv->assertOk();
        $this->assertStringContainsString('Serial', $hwCsv->streamedContent());
    }

    public function test_auditoria_fisica_deshabilitada_404(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('reportes.pdf', 'auditoria_fisica'))->assertNotFound();
    }

    private function seedMinimo(): void
    {
        $tipoPc = Tipo::create(['Nombre' => 'Portátil']);
        $tipoImp = Tipo::create(['Nombre' => 'Impresora']);
        $tipoCam = Tipo::create(['Nombre' => 'Cámara']);
        $marca = Marca::create(['Nombre' => 'Dell']);
        $modelo = Modelo::create(['Nombre' => 'Lat', 'MarcaID' => $marca->MarcaID]);
        $prop = Propietario::create(['Nombre' => 'Induma']);
        $prov = Proveedor::create(['ProveedorID' => 'P-R', 'Nombre' => 'Prov']);
        $leasing = Leasing::create([
            'Entidad' => 'Local',
            'Contrato' => 'C-R',
            'FechaInicio' => now()->toDateString(),
            'FechaVencimiento' => now()->addYear()->toDateString(),
        ]);
        $ubi = Ubicacion::create(['UbicacionNombre' => 'Sede Tesorito']);
        $userInv = UsuarioInv::create([
            'UsuarioInvID' => 'U-R1',
            'UsuarioInvNombre' => 'Usuario Reporte',
            'UsuarioInvArea' => 'TI',
        ]);

        foreach ([
            ['REP-PC-1', $tipoPc->TipoID],
            ['REP-IMP-1', $tipoImp->TipoID],
            ['REP-CAM-1', $tipoCam->TipoID],
        ] as [$serial, $tipoId]) {
            Hardware::create([
                'Hw_Serial' => $serial,
                'Hw_Nombre' => 'Equipo '.$serial,
                'TipoID' => $tipoId,
                'ModeloID' => $modelo->ModeloID,
                'PropietarioID' => $prop->PropietarioID,
                'ProveedorID' => $prov->ProveedorID,
                'LeasingID' => $leasing->LeasingID,
                'UbicacionId' => $ubi->UbicacionId,
                'UsuarioInvID' => $userInv->UsuarioInvID,
                'Activo' => true,
                'Hw_FechaFinGarantia' => now()->addDays(20)->toDateString(),
            ]);
        }

        $tipoSoft = Tipo_Software::create(['Soft_Tipo_Nombre' => 'Office']);
        $soft = Software_Licenciado::create([
            'Soft_Tipo_Id' => $tipoSoft->Soft_Tipo_Id,
            'Software_Nombre' => 'Suite Reporte',
            'Software_Version' => '1',
            'Software_Cantidad' => 5,
        ]);
        SoftwareLicencia::create([
            'software_id' => $soft->Software_Id,
            'version' => '1',
            'fecha_vencimiento' => now()->addMonths(2)->toDateString(),
            'puestos_autorizados' => 5,
        ]);

        Mantenimiento::create([
            'Hw_Serial' => 'REP-PC-1',
            'tipo' => 'preventivo',
            'estado' => 'programado',
            'fecha_programada' => now()->addDays(7)->toDateString(),
            'diagnostico' => 'Visible normal',
            'diagnostico_reservado' => false,
        ]);

        Cambio_de_Usuario::create([
            'Hard_Srl' => 'REP-PC-1',
            'TipoMovimiento' => HardwareHistorial::TIPO_USUARIO,
            'ValorAnterior' => 'A',
            'ValorNuevo' => 'B',
            'RegistradoPor' => 'admin@induma.com.co',
            'Motivo' => 'Cambio prueba',
            'UsuarioActual' => 'B',
            'FechaCambio' => now()->toDateString(),
        ]);
        Cambio_de_Usuario::create([
            'Hard_Srl' => 'REP-PC-1',
            'TipoMovimiento' => HardwareHistorial::TIPO_BAJA,
            'ValorAnterior' => 'activo',
            'ValorNuevo' => 'baja',
            'RegistradoPor' => 'admin@induma.com.co',
            'Motivo' => 'Fin de vida',
            'UsuarioActual' => 'baja',
            'FechaCambio' => now()->toDateString(),
        ]);
    }

    private function seedExtraHardware(string $serial): void
    {
        $hw = Hardware::first();
        Hardware::create([
            'Hw_Serial' => $serial,
            'Hw_Nombre' => 'Extra',
            'TipoID' => $hw->TipoID,
            'ModeloID' => $hw->ModeloID,
            'PropietarioID' => $hw->PropietarioID,
            'ProveedorID' => $hw->ProveedorID,
            'LeasingID' => $hw->LeasingID,
            'UbicacionId' => $hw->UbicacionId,
            'Activo' => true,
        ]);
    }
}
