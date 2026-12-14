<?php

namespace App\Services\Reportes;

use App\Models\Hardware;
use App\Models\User;
use App\Services\HardwareBitacora;
use App\Services\Reportes\Builders\BajasBuilder;
use App\Services\Reportes\Builders\GarantiasBuilder;
use App\Services\Reportes\Builders\HardwareInventoryBuilder;
use App\Services\Reportes\Builders\MantenimientosBuilder;
use App\Services\Reportes\Builders\MovimientosBuilder;
use App\Services\Reportes\Builders\ResumenEjecutivoBuilder;
use App\Services\Reportes\Builders\SoftwareLicenciasBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReportCenter
{
    public function __construct(
        private readonly ReportFilterValidator $validator,
        private readonly HardwareInventoryBuilder $hardware,
        private readonly SoftwareLicenciasBuilder $software,
        private readonly MantenimientosBuilder $mantenimientos,
        private readonly GarantiasBuilder $garantias,
        private readonly MovimientosBuilder $movimientos,
        private readonly BajasBuilder $bajas,
        private readonly ResumenEjecutivoBuilder $resumen,
        private readonly HardwareBitacora $bitacora,
    ) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    public function catalogoVisible(User $user): array
    {
        $out = [];
        foreach (config('reportes.catalogo', []) as $key => $meta) {
            if (! empty($meta['disabled'])) {
                continue;
            }
            if (! empty($meta['admin_only']) && ! $user->esAdmin()) {
                continue;
            }
            $out[$key] = $meta;
        }

        return $out;
    }

    public function assertAllowed(string $key, User $user): array
    {
        $meta = config("reportes.catalogo.{$key}");
        abort_if(! is_array($meta) || ! empty($meta['disabled']), 404);
        abort_if(! empty($meta['admin_only']) && ! $user->esAdmin(), 403);

        return $meta;
    }

    public function generatePdf(string $key, Request $request, User $user): Response
    {
        $meta = $this->assertAllowed($key, $user);
        $filtros = $this->validator->validate($request, $meta['filtros'] ?? []);
        $result = $this->build($key, $meta, $filtros, $user);

        $this->registrarBitacora($key, $filtros, $user);

        $pdf = Pdf::loadView('reportes.pdf.documento', [
            'result' => $result,
            'usuario' => $user->email ?? $user->name ?? 'usuario',
            'generado' => now('America/Bogota'),
        ])->setPaper('a4', $result->paper === 'landscape' ? 'landscape' : 'portrait');

        $fecha = now('America/Bogota')->format('Y-m-d');
        $filename = 'reporte-'.$key.'-'.$fecha.'.pdf';

        return $pdf->download($filename);
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $filtros
     */
    public function build(string $key, array $meta, array $filtros, User $user): ReportResult
    {
        return match ($key) {
            'inventario' => $this->hardware->build($key, $meta['titulo'], $meta['paper'], null, $filtros, $user),
            'computadores' => $this->hardware->build($key, $meta['titulo'], $meta['paper'], 'computadores', $filtros, $user),
            'impresoras' => $this->hardware->build($key, $meta['titulo'], $meta['paper'], 'impresoras', $filtros, $user),
            'camaras' => $this->hardware->build($key, $meta['titulo'], $meta['paper'], 'camaras', $filtros, $user),
            'software' => $this->software->build($filtros, $user),
            'mantenimientos' => $this->mantenimientos->build($filtros, $user),
            'garantias' => $this->garantias->build($filtros, $user),
            'movimientos' => $this->movimientos->build($filtros, $user),
            'bajas' => $this->bajas->build($filtros, $user),
            'resumen' => $this->resumen->build($user),
            default => abort(404),
        };
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function registrarBitacora(string $key, array $filtros, User $user): void
    {
        $safe = [];
        foreach ($filtros as $k => $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $safe[$k] = is_scalar($v) ? (string) $v : json_encode($v);
        }
        $detalle = 'generación reporte PDF '.$key;
        if ($safe !== []) {
            $detalle .= ' filtros='.http_build_query($safe);
        }

        $stub = new Hardware([
            'Hw_Serial' => 'REPORTE',
            'Hw_Nombre' => 'Centro de reportes',
        ]);
        $stub->exists = false;

        $this->bitacora->registrarEvento($stub, $detalle, $user);
    }
}
