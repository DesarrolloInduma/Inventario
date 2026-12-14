<?php

namespace App\Services;

use App\Models\Hardware;
use App\Models\Hard_Soft;
use App\Models\Mantenimiento;
use App\Models\Software_Licenciado;
use App\Models\SoftwareInstalacion;
use App\Models\SoftwareLicencia;
use App\Support\SqlServer;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardInteligencia
{
    /**
     * @return array<string, mixed>
     */
    public function build(AlertasInventario $alertas, ?Carbon $hoy = null): array
    {
        $hoy = ($hoy ?? now())->copy()->startOfDay();
        $alertasResumen = $alertas->resumen($hoy);

        $totalHardware = Hardware::count();
        $activos = Hardware::where('Activo', true)->count();
        $inactivos = Hardware::where('Activo', false)->count();

        $asignados = Hardware::where('Activo', true)->whereNotNull('UsuarioInvID')->where('UsuarioInvID', '!=', '')->count();
        $disponibles = Hardware::where('Activo', true)
            ->where(function ($q) {
                $q->whereNull('UsuarioInvID')->orWhere('UsuarioInvID', '');
            })
            ->count();

        $ubicacionNombre = SqlServer::qi('Ubicacion.UbicacionNombre');
        $ubicacionExpr = "COALESCE({$ubicacionNombre}, 'Sin ubicación')";

        $porUbicacion = DB::table('Hardware')
            ->leftJoin('Ubicacion', 'Ubicacion.UbicacionId', '=', 'Hardware.UbicacionId')
            ->where('Hardware.Activo', true)
            ->selectRaw("{$ubicacionExpr} as etiqueta, COUNT(*) as total")
            ->groupBy(DB::raw($ubicacionExpr))
            ->orderByDesc('total')
            ->get();

        $tipoNombre = SqlServer::qi('Tipo.Nombre');
        $equiposPorTipo = DB::table('Hardware')
            ->join('Tipo', 'Tipo.TipoID', '=', 'Hardware.TipoID')
            ->selectRaw("{$tipoNombre} as etiqueta, COUNT(*) as total")
            ->groupBy(DB::raw($tipoNombre))
            ->orderByDesc('total')
            ->get();

        $marcaNombre = SqlServer::qi('Marca.Nombre');
        $marcaExpr = "COALESCE({$marcaNombre}, 'Sin marca')";
        $equiposPorMarca = DB::table('Hardware')
            ->join('Modelo', 'Modelo.ModeloID', '=', 'Hardware.ModeloID')
            ->leftJoin('Marca', 'Marca.MarcaID', '=', 'Modelo.MarcaID')
            ->selectRaw("{$marcaExpr} as etiqueta, COUNT(*) as total")
            ->groupBy(DB::raw($marcaExpr))
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        $inicio = $hoy->copy()->subMonths(5)->startOfMonth();
        $mesExpression = SqlServer::yearMonth('mantenimiento_fecha');
        $mantenimientosPorMes = Mantenimiento::query()
            ->whereNotNull('mantenimiento_fecha')
            ->where('mantenimiento_fecha', '>=', $inicio->toDateString())
            ->selectRaw("{$mesExpression} as mes, COUNT(*) as total")
            ->groupBy(DB::raw($mesExpression))
            ->orderBy('mes')
            ->get()
            ->keyBy('mes');

        $meses = collect();
        for ($i = 5; $i >= 0; $i--) {
            $clave = $hoy->copy()->subMonths($i)->format('Y-m');
            $meses->push((object) [
                'mes' => $clave,
                'etiqueta' => ucfirst($hoy->copy()->subMonths($i)->translatedFormat('M')),
                'total' => (int) ($mantenimientosPorMes[$clave]->total ?? 0),
            ]);
        }

        $hoyFecha = $hoy->toDateString();
        $limite30 = $hoy->copy()->addDays(30)->toDateString();
        $mantHechos = Mantenimiento::query()
            ->where(function ($query) {
                $query->where('estado', 'completado')->orWhereNull('estado');
            })
            ->count();
        $mantProgramados = Mantenimiento::query()
            ->where('estado', 'programado')
            ->where(function ($query) use ($hoyFecha) {
                $query->whereNull('fecha_programada')->orWhereDate('fecha_programada', '>=', $hoyFecha);
            })
            ->count();
        $mantVencidos = Mantenimiento::query()
            ->where('estado', 'programado')
            ->whereDate('fecha_programada', '<', $hoyFecha)
            ->count();
        $mantProximos30 = Mantenimiento::query()
            ->whereIn('estado', ['programado', 'en_proceso'])
            ->whereDate('fecha_programada', '>=', $hoyFecha)
            ->whereDate('fecha_programada', '<=', $limite30)
            ->count();
        $mantPendientes = (int) ($alertasResumen['por_tipo']['mantenimiento'] ?? 0);
        $mantAlDia = max(0, $activos - $mantPendientes);

        $antiguedad = $this->antiguedadBuckets($hoy);

        $licencias = Software_Licenciado::query()
            ->selectRaw('COALESCE(SUM('.SqlServer::qi('Software_Cantidad').'), 0) as compradas')
            ->first();

        $estadoSvc = app(SoftwareLicenciaEstado::class);
        $licenciasVigencia = SoftwareLicencia::query()->with('instalaciones')->get();
        $porVencer = $licenciasVigencia->filter(fn (SoftwareLicencia $l) => $estadoSvc->estado($l, $hoy) === 'por_vencer')->count();
        $vencidas = $licenciasVigencia->filter(fn (SoftwareLicencia $l) => $estadoSvc->estado($l, $hoy) === 'vencida')->count();
        $excesos = $licenciasVigencia->filter(fn (SoftwareLicencia $l) => $l->enExceso())->count();
        $sinAsignar = $licenciasVigencia->filter(fn (SoftwareLicencia $l) => $l->sinInstalaciones())->count();

        return [
            'metricas' => [
                'total' => $totalHardware,
                'activos' => $activos,
                'inactivos' => $inactivos,
                'asignados' => $asignados,
                'disponibles' => $disponibles,
                'mant_hechos' => $mantHechos,
                'mant_pendientes' => $mantPendientes,
                'mant_al_dia' => $mantAlDia,
                'mant_programados' => $mantProgramados,
                'mant_vencidos' => $mantVencidos,
                'mant_proximos_30' => $mantProximos30,
            ],
            'alertasResumen' => $alertasResumen,
            'chartTipos' => [
                'labels' => $equiposPorTipo->pluck('etiqueta'),
                'data' => $equiposPorTipo->pluck('total'),
            ],
            'chartMarcas' => [
                'labels' => $equiposPorMarca->pluck('etiqueta'),
                'data' => $equiposPorMarca->pluck('total'),
            ],
            'chartMantenimientos' => [
                'labels' => $meses->pluck('etiqueta'),
                'data' => $meses->pluck('total'),
            ],
            'chartUbicaciones' => [
                'labels' => $porUbicacion->pluck('etiqueta'),
                'data' => $porUbicacion->pluck('total'),
            ],
            'chartEstado' => [
                'labels' => collect(['Activos', 'Inactivos']),
                'data' => collect([$activos, $inactivos]),
            ],
            'chartAsignacion' => [
                'labels' => collect(['Asignados', 'Disponibles']),
                'data' => collect([$asignados, $disponibles]),
            ],
            'chartAntiguedad' => [
                'labels' => $antiguedad->keys()->values(),
                'data' => $antiguedad->values()->values(),
            ],
            'chartMantEstado' => [
                'labels' => collect(['Al día', 'Pendientes / vencidos']),
                'data' => collect([$mantAlDia, $mantPendientes]),
            ],
            'licenciasResumen' => [
                'asignadas' => max(Hard_Soft::count(), SoftwareInstalacion::count()),
                'compradas' => (int) ($licencias->compradas ?? 0),
                'por_vencer' => $porVencer,
                'vencidas' => $vencidas,
                'excesos' => $excesos,
                'sin_asignar' => $sinAsignar,
            ],
            'recientes' => Hardware::with(['tipo', 'modelo.marca', 'usuarioInv'])
                ->orderByDesc('Hw_FechaEntrega')
                ->orderBy('Hw_Serial')
                ->take(6)
                ->get(),
        ];
    }

    /**
     * @return Collection<string, int>
     */
    public function antiguedadBuckets(Carbon $hoy): Collection
    {
        $buckets = [
            '0–1 años' => 0,
            '1–3 años' => 0,
            '3–5 años' => 0,
            '5+ años' => 0,
            'Sin fecha' => 0,
        ];

        Hardware::query()
            ->where('Activo', true)
            ->get(['Hw_FechaIngresoInventario', 'Hw_FechaEntrega'])
            ->each(function (Hardware $hw) use (&$buckets, $hoy) {
                $fecha = $hw->Hw_FechaIngresoInventario ?? $hw->Hw_FechaEntrega;
                if (! $fecha) {
                    $buckets['Sin fecha']++;

                    return;
                }

                $anios = $fecha->copy()->startOfDay()->diffInDays($hoy) / 365.25;
                if ($anios < 1) {
                    $buckets['0–1 años']++;
                } elseif ($anios < 3) {
                    $buckets['1–3 años']++;
                } elseif ($anios < 5) {
                    $buckets['3–5 años']++;
                } else {
                    $buckets['5+ años']++;
                }
            });

        return collect($buckets);
    }
}
