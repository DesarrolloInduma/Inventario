<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TecnologiaWorkbookUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_tecnologia_workbook_uploads_via_ui(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@inventario.local')->firstOrFail();

        $src = storage_path('app/imports/Inventario_Tecnologia_Actu.xlsx');
        $this->assertFileExists($src);

        $tmp = storage_path('app/testing/ui_'.uniqid('', true).'.xlsx');
        if (! is_dir(dirname($tmp))) {
            mkdir(dirname($tmp), 0755, true);
        }
        copy($src, $tmp);

        // Reproduce Windows finfo: xlsx often arrives as application/octet-stream.
        $upload = new UploadedFile($tmp, 'Inventario_Tecnologia_Actu.xlsx', 'application/octet-stream', null, true);

        $resp = $this->actingAs($admin)->post(route('import.store'), ['archivo' => $upload]);
        $resp->assertRedirect(route('import.create'));
        $resp->assertSessionHas('ok');
        $resp->assertSessionHas('import_report');

        $report = session('import_report');
        $this->assertGreaterThanOrEqual(10, $report['created'] + $report['updated']);
        $this->assertSame(0, count($report['errors']));
    }
}