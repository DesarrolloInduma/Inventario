<?php

namespace Tests\Feature;

use App\Models\Hardware;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\User;
use App\Services\InventoryExcelImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class InventoryExcelImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_import_page_and_consulta_cannot(): void
    {
        $this->seed();

        $admin = User::where('email', 'admin@inventario.local')->firstOrFail();
        $consulta = User::where('email', 'consulta@inventario.local')->firstOrFail();

        $this->actingAs($admin)->get(route('import.create'))->assertOk();
        $this->actingAs($consulta)->get(route('import.create'))->assertForbidden();
    }

    public function test_import_upserts_by_serial_and_maps_spanish_headers(): void
    {
        $this->seed();

        $path = $this->makeSampleWorkbook([
            ['Serial', 'Marca', 'Modelo', 'Procesador', 'Velocidad', 'RAM', 'Disco duro', 'A quien pertenece', 'Área', 'Correo', 'Fecha de entrega', 'Fecha de ingreso al inventario', 'Estado'],
            ['TESTSERIAL01', 'Dell', 'Latitude 3420', 'Intel Core i5-1135G7', '2.40 GHz', '16GB', '512GB', 'Ana Pérez', 'Comercial', 'aperez@externo.com', '2026-09-01', '2026-08-15', 'Bueno'],
            ['', 'Dell', 'Latitude 3420', '', '', '', '', 'Sin serial', 'TI', '', '', '', ''],
        ]);

        $report = app(InventoryExcelImporter::class)->import($path);

        $this->assertSame(1, $report['created']);
        $this->assertSame(0, $report['updated']);
        $this->assertNotEmpty($report['skipped']);

        $hw = Hardware::find('TESTSERIAL01');
        $this->assertNotNull($hw);
        $this->assertSame('Bueno', $hw->Hw_Estado);
        $this->assertSame('16GB', $hw->Hw_Ram);
        $this->assertNotNull($hw->Hw_FechaEntrega);
        $this->assertSame('2026-09-01', $hw->Hw_FechaEntrega->toDateString());
        $this->assertSame('2026-08-15', $hw->Hw_FechaIngresoInventario->toDateString());
        $this->assertSame('Ana Pérez', $hw->usuarioInv->UsuarioInvNombre);
        $this->assertStringEndsWith('@induma.com.co', (string) $hw->usuarioInv->UsuarioInvCorreo);
        $this->assertSame('Comercial', $hw->usuarioInv->UsuarioInvArea);
        $this->assertSame('Latitude 3420', $hw->modelo->Nombre);
        $this->assertSame('Dell', $hw->modelo->marca->Nombre);

        // Second import updates
        $path2 = $this->makeSampleWorkbook([
            ['SERIAL', 'MARCA', 'MODELO', 'RAM', 'A QUIEN PERTENECE', 'AREA'],
            ['TESTSERIAL01', 'Dell', 'Latitude 3420', '32GB', 'Ana Pérez', 'Comercial'],
        ]);
        $report2 = app(InventoryExcelImporter::class)->import($path2);
        $this->assertSame(0, $report2['created']);
        $this->assertSame(1, $report2['updated']);
        $this->assertSame('32GB', Hardware::find('TESTSERIAL01')->Hw_Ram);
    }

    public function test_essential_15_maps_to_acer_model_not_brand(): void
    {
        $this->seed();

        $path = $this->makeSampleWorkbook([
            ['Serial equipo', 'Modelo', 'Usuario'],
            ['ESSEN001', 'Essential 15 Pro', 'Luis Gómez'],
        ]);

        app(InventoryExcelImporter::class)->import($path);

        $hw = Hardware::with('modelo.marca')->find('ESSEN001');
        $this->assertNotNull($hw);
        $this->assertSame('Essential 15', $hw->modelo->Nombre);
        $this->assertSame('Acer', $hw->modelo->marca->Nombre);
        $this->assertNull(Marca::where('Nombre', 'Essential 15')->first());
        $this->assertTrue(Modelo::where('Nombre', 'Essential 15')->whereHas('marca', fn ($q) => $q->where('Nombre', 'Acer'))->exists());
    }

    public function test_admin_upload_endpoint_imports_file(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@inventario.local')->firstOrFail();

        $tmp = $this->makeSampleWorkbook([
            ['Serial', 'Marca', 'Modelo', 'A quien pertenece', 'Área'],
            ['UPLOAD001', 'HP', 'ProBook 450 G8', 'Carla Ruiz', 'TI'],
        ]);

        $upload = new UploadedFile($tmp, 'inventario.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($admin)
            ->post(route('import.store'), ['archivo' => $upload])
            ->assertRedirect(route('import.create'))
            ->assertSessionHas('ok')
            ->assertSessionHas('import_report');

        $this->assertDatabaseHas('Hardware', ['Hw_Serial' => 'UPLOAD001']);
    }

    public function test_purchase_value_columns_are_ignored(): void
    {
        $this->seed();

        $path = $this->makeSampleWorkbook([
            ['Serial', 'Modelo', 'Valor compra', 'Precio', 'Usuario'],
            ['NOVPRICE1', 'Latitude 3420', '1500000', '2000000', 'Pedro'],
        ]);

        $report = app(InventoryExcelImporter::class)->import($path);
        $this->assertContains('Valor compra', $report['ignored_headers']);
        $this->assertDatabaseHas('Hardware', ['Hw_Serial' => 'NOVPRICE1']);
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('Hardware', 'Hw_ValorCompra'));
    }

    public function test_serie_header_and_example_rows_from_tecnologia_workbook(): void
    {
        $this->seed();

        $path = $this->makeSampleWorkbook([
            ['Marca', 'Modelo', 'Serie', 'Nombre del equipo', 'Usuario asignado', 'Área / ubicación', 'Estado', 'RAM (GB)', 'Almacenamiento (GB)', 'Tipo de disco', 'Observaciones'],
            ['Lenovo', 'ThinkPad E14', 'PF3ABC12', 'PORT-EX', 'Laura Gómez', 'Contabilidad', 'Activo', '16', '512', 'SSD', 'EJEMPLO: no borre esta fila'],
            ['Dell Inc.', 'Latitude 3410', '9Y6KZ93', 'T_TI6', 'INDUMA\\practicante.infra', 'TI', 'Activo', '16', '477', 'SSD', ''],
        ], 'Portátiles');

        $report = app(InventoryExcelImporter::class)->import($path);

        $this->assertSame(1, $report['created']);
        $this->assertTrue(collect($report['skipped'])->contains(fn ($s) => str_contains($s['reason'], 'ejemplo')));

        $hw = Hardware::with('usuarioInv', 'modelo.marca')->find('9Y6KZ93');
        $this->assertNotNull($hw);
        $this->assertSame('T_TI6', $hw->Hw_Nombre);
        $this->assertSame('Dell', $hw->modelo->marca->Nombre);
        $this->assertSame('SSD 477 GB', $hw->Hw_Disco_Duro);
        $this->assertTrue((bool) $hw->Activo);
        $this->assertSame('practicante.infra', $hw->usuarioInv->UsuarioInvNombre);
        $this->assertStringContainsString('practicante.infra', (string) $hw->usuarioInv->UsuarioInvCorreo);
        $this->assertStringEndsWith('@induma.com.co', (string) $hw->usuarioInv->UsuarioInvCorreo);
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function makeSampleWorkbook(array $rows, string $sheetTitle = 'Inventario'): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($sheetTitle);
        foreach ($rows as $r => $cols) {
            foreach ($cols as $c => $value) {
                $sheet->setCellValue([$c + 1, $r + 1], $value);
            }
        }

        $dir = storage_path('app/testing');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $path = $dir.'/import_'.uniqid('', true).'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }
}
