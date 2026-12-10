<?php

namespace Tests\Feature;

use App\Models\Auditoria;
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
use App\Services\InventoryExcelImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class Phase1FortalecimientoTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_fails_without_propietario_proveedor_leasing_ubicacion(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $tipo = Tipo::create(['Nombre' => 'Portátil']);
        $marca = Marca::create(['Nombre' => 'Dell']);
        $modelo = Modelo::create(['Nombre' => 'Latitude', 'MarcaID' => $marca->MarcaID]);

        $this->actingAs($user)->post(route('hardware.store'), [
            'Hw_Serial' => 'NOCAT-001',
            'Hw_Nombre' => 'Sin catálogos',
            'TipoID' => $tipo->TipoID,
            'ModeloID' => $modelo->ModeloID,
            'procesador_nombre' => 'Intel i5',
            'usuario_id' => 'U1',
            'usuario_nombre' => 'Ana',
            'usuario_area' => 'TI',
            'usuario_correo' => 'ana@induma.com.co',
        ])->assertSessionHasErrors(['PropietarioID', 'ProveedorID', 'LeasingID', 'UbicacionId']);

        $this->assertDatabaseMissing('Hardware', ['Hw_Serial' => 'NOCAT-001']);
    }

    public function test_form_shows_required_catalog_selects(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        Tipo::create(['Nombre' => 'Portátil']);

        $this->actingAs($user)->get(route('hardware.create'))
            ->assertOk()
            ->assertSee('Propietario')
            ->assertSee('Proveedor')
            ->assertSee('Leasing / contrato')
            ->assertSee('Ubicación')
            ->assertSee('name="PropietarioID"', false)
            ->assertSee('name="UbicacionId"', false);
    }

    public function test_acta_rejects_executable_extension(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $hardware = $this->seedHardware();

        $bad = UploadedFile::fake()->create('malware.exe', 20, 'application/octet-stream');

        $this->actingAs($user)
            ->post(route('hardware.actas.store', $hardware->Hw_Serial), [
                'archivo' => $bad,
                'titulo' => 'Malo',
            ])
            ->assertSessionHasErrors(['archivo']);
    }

    public function test_usuario_correo_must_be_induma_domain(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        [$tipo, $modelo, $propietario, $proveedor, $leasing, $ubicacion] = $this->catalogBundle();

        $this->actingAs($user)->post(route('hardware.store'), [
            'Hw_Serial' => 'MAIL-001',
            'Hw_Nombre' => 'Mail fail',
            'TipoID' => $tipo->TipoID,
            'ModeloID' => $modelo->ModeloID,
            'procesador_nombre' => 'Intel i5',
            'usuario_id' => 'UM1',
            'usuario_nombre' => 'Ext',
            'usuario_area' => 'TI',
            'usuario_correo' => 'ext@gmail.com',
            'PropietarioID' => $propietario->PropietarioID,
            'ProveedorID' => $proveedor->ProveedorID,
            'LeasingID' => $leasing->LeasingID,
            'UbicacionId' => $ubicacion->UbicacionId,
        ])->assertSessionHasErrors(['usuario_correo']);
    }

    public function test_hardware_update_writes_bitacora_auditoria(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'email' => 'admin@inventario.local']);
        $hardware = $this->seedHardware();
        $beforeEstado = $hardware->Hw_Estado;

        $this->actingAs($user)->put(route('hardware.update', $hardware->Hw_Serial), [
            'Hw_Serial' => $hardware->Hw_Serial,
            'Hw_Nombre' => $hardware->Hw_Nombre,
            'TipoID' => $hardware->TipoID,
            'ModeloID' => $hardware->ModeloID,
            'PropietarioID' => $hardware->PropietarioID,
            'ProveedorID' => $hardware->ProveedorID,
            'LeasingID' => $hardware->LeasingID,
            'UbicacionId' => $hardware->UbicacionId,
            'procesador_nombre' => 'Intel Core i7',
            'usuario_id' => $hardware->UsuarioInvID,
            'usuario_nombre' => 'Maria Gomez',
            'usuario_area' => 'Finanzas',
            'usuario_correo' => 'maria@induma.com.co',
            'Hw_Estado' => 'En reparación',
            'Activo' => 1,
        ])->assertRedirect(route('hardware.show', $hardware->Hw_Serial));

        $this->assertNotSame($beforeEstado, 'En reparación');
        $this->assertDatabaseHas('Hardware', [
            'Hw_Serial' => $hardware->Hw_Serial,
            'Hw_Estado' => 'En reparación',
        ]);
        $this->assertTrue(
            Auditoria::query()->where('Hw_Serial', $hardware->Hw_Serial)
                ->where('Observaciones', 'like', '%[BITÁCORA]%')
                ->exists()
        );
    }

    public function test_import_rejects_invalid_serial_characters(): void
    {
        $this->seed();
        $path = $this->makeWorkbook([
            ['Serial', 'Marca', 'Modelo', 'Usuario'],
            ['BAD SERIAL!!', 'Dell', 'Latitude 3420', 'Ana'],
        ]);

        $report = app(InventoryExcelImporter::class)->import($path);
        $this->assertSame(0, $report['created']);
        $this->assertNotEmpty($report['errors']);
        $this->assertStringContainsString('caracteres no permitidos', $report['errors'][0]['message']);
    }

    private function seedHardware(): Hardware
    {
        [$tipo, $modelo, $propietario, $proveedor, $leasing, $ubicacion] = $this->catalogBundle();
        UsuarioInv::create([
            'UsuarioInvID' => 'USR002',
            'UsuarioInvNombre' => 'Maria Gomez',
            'UsuarioInvArea' => 'Finanzas',
            'UsuarioInvCorreo' => 'maria@induma.com.co',
        ]);
        $proc = \App\Models\Procesador::create(['Nombre' => 'Intel Core i7']);

        return Hardware::create([
            'Hw_Serial' => 'BIT-001',
            'Hw_Nombre' => 'Laptop bit',
            'ProcesadorID' => $proc->ProcesadorID,
            'TipoID' => $tipo->TipoID,
            'ModeloID' => $modelo->ModeloID,
            'UsuarioInvID' => 'USR002',
            'PropietarioID' => $propietario->PropietarioID,
            'ProveedorID' => $proveedor->ProveedorID,
            'LeasingID' => $leasing->LeasingID,
            'UbicacionId' => $ubicacion->UbicacionId,
            'Hw_Estado' => 'Bueno',
            'Activo' => true,
        ]);
    }

    /** @return array{0:Tipo,1:Modelo,2:Propietario,3:Proveedor,4:Leasing,5:Ubicacion} */
    private function catalogBundle(): array
    {
        $tipo = Tipo::create(['Nombre' => 'Portátil']);
        $marca = Marca::create(['Nombre' => 'Lenovo']);
        $modelo = Modelo::create(['Nombre' => 'ThinkPad', 'MarcaID' => $marca->MarcaID]);
        $propietario = Propietario::create(['Nombre' => 'INDUMA']);
        $proveedor = Proveedor::create(['ProveedorID' => 'PROV-P1', 'Nombre' => 'Prov']);
        $leasing = Leasing::create([
            'Entidad' => 'Leasing',
            'Contrato' => 'C-1',
            'FechaInicio' => now()->toDateString(),
            'FechaVencimiento' => now()->addYear()->toDateString(),
        ]);
        $ubicacion = Ubicacion::create(['UbicacionNombre' => 'Sede']);

        return [$tipo, $modelo, $propietario, $proveedor, $leasing, $ubicacion];
    }

    /** @param list<list<string>> $rows */
    private function makeWorkbook(array $rows): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        foreach ($rows as $r => $cols) {
            foreach ($cols as $c => $value) {
                $sheet->setCellValue([$c + 1, $r + 1], $value);
            }
        }
        $dir = storage_path('app/testing');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $path = $dir.'/p1_'.uniqid('', true).'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }
}