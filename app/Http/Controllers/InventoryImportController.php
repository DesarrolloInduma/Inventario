<?php

namespace App\Http\Controllers;

use App\Services\InventoryExcelImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

class InventoryImportController extends Controller
{
    public function create()
    {
        return view('import.create');
    }

    public function store(Request $request, InventoryExcelImporter $importer)
    {
        $data = $request->validate([
            'archivo' => [
                'required',
                'file',
                'max:10240',
                // Windows/finfo often reports xlsx as application/zip or octet-stream;
                // validate by extension (and accept common Excel MIME types as backup).
                'extensions:xlsx,xlsm,xls',
                'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel.sheet.macroEnabled.12,application/vnd.ms-excel,application/zip,application/octet-stream,application/CDFV2',
            ],
        ], [
            'archivo.required' => 'Seleccione un archivo Excel.',
            'archivo.extensions' => 'Solo se admiten archivos .xlsx, .xlsm o .xls.',
            'archivo.mimetypes' => 'Solo se admiten archivos .xlsx, .xlsm o .xls.',
            'archivo.max' => 'El archivo no puede superar 10 MB.',
        ]);

        $file = $data['archivo'];
        $stored = $file->storeAs(
            'imports',
            'inventario_'.now()->format('Ymd_His').'_'.preg_replace('/[^a-zA-Z0-9._-]/', '_', $file->getClientOriginalName()),
            'local'
        );

        $absolute = Storage::disk('local')->path($stored);

        try {
            $report = $importer->import($absolute);
        } catch (Throwable $e) {
            report($e);

            return back()
                ->withInput()
                ->withErrors(['archivo' => 'No se pudo leer el Excel: '.$e->getMessage()]);
        }

        return redirect()
            ->route('import.create')
            ->with('ok', sprintf(
                'Importación terminada: %d creados, %d actualizados, %d omitidos, %d errores, %d observaciones.',
                $report['created'],
                $report['updated'],
                count($report['skipped']),
                count($report['errors']),
                $report['observations']
            ))
            ->with('import_report', $report);
    }
}
