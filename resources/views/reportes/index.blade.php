@extends('layouts.app')
@section('title', 'Reportes')
@section('page_title', 'Centro de reportes')

@section('content')
<p class="mb-5 max-w-3xl text-sm text-slate-500">Genere PDF al vuelo con filtros validados. El CSV del dashboard no cambia.
    @if(!$esAdmin) Como consultador no verá fechas restringidas, claves, documentos ni reportes administrativos. @endif
</p>

<div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
    @foreach($catalogo as $key => $meta)
        <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-card" x-data="{ open: false }">
            <div class="flex items-start gap-3">
                <span class="grid size-11 place-items-center rounded-2xl bg-slate-50 text-[#b3072d]"><i class="bi {{ $meta['icono'] }} text-xl"></i></span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-extrabold text-slate-800">{{ $meta['titulo'] }}</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ $meta['descripcion'] }}</p>
                    @if(!empty($meta['admin_only']))
                        <span class="mt-2 inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-bold uppercase text-amber-800">Solo admin</span>
                    @endif
                </div>
            </div>

            <form method="GET" action="{{ route('reportes.pdf', $key) }}" data-no-loader class="mt-4 space-y-2">
                @php($filtros = $meta['filtros'] ?? [])
                @if(in_array('sede', $filtros, true))
                    <select name="sede" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                        <option value="">Sede (todas)</option>
                        @foreach($sedes as $sede)
                            <option value="{{ $sede }}">{{ $sede }}</option>
                        @endforeach
                    </select>
                @endif
                @if(in_array('ubicacion', $filtros, true))
                    <select name="ubicacion" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                        <option value="">Ubicación (todas)</option>
                        @foreach($ubicaciones as $u)
                            <option value="{{ $u->UbicacionId }}">{{ $u->UbicacionNombre }}</option>
                        @endforeach
                    </select>
                @endif
                @if(in_array('responsable', $filtros, true))
                    <select name="responsable" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                        <option value="">Responsable (todos)</option>
                        @foreach($responsables as $r)
                            <option value="{{ $r->UsuarioInvID }}">{{ $r->UsuarioInvNombre }}</option>
                        @endforeach
                    </select>
                @endif
                @if(in_array('estado', $filtros, true))
                    <select name="estado" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                        <option value="">Estado (todos)</option>
                        @if(in_array($key, ['inventario','computadores','impresoras','camaras'], true))
                            <option value="activo">Activo</option>
                            <option value="inactivo">Inactivo</option>
                        @elseif($key === 'software')
                            <option value="vigente">Vigente</option>
                            <option value="por_vencer">Por vencer</option>
                            <option value="vencida">Vencida</option>
                            <option value="perpetua">Perpetua</option>
                        @elseif($key === 'mantenimientos')
                            <option value="programado">Programado</option>
                            <option value="en_proceso">En proceso</option>
                            <option value="completado">Completado</option>
                            <option value="cancelado">Cancelado</option>
                            <option value="vencido">Vencido</option>
                        @elseif($key === 'garantias')
                            <option value="garantia_vigente">Garantía vigente</option>
                            <option value="garantia_por_vencer">Garantía por vencer</option>
                            <option value="garantia_vencida">Garantía vencida</option>
                        @endif
                    </select>
                @endif
                @if(in_array('categoria', $filtros, true))
                    <select name="categoria" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                        <option value="">Categoría (todas)</option>
                        @if($key === 'mantenimientos')
                            <option value="preventivo">Preventivo</option>
                            <option value="correctivo">Correctivo</option>
                        @elseif($key === 'movimientos')
                            <option value="usuario">Usuario</option>
                            <option value="ubicacion">Ubicación</option>
                            <option value="reactivacion">Reactivación</option>
                        @endif
                    </select>
                @endif
                @if(in_array('periodo', $filtros, true))
                    <div class="grid grid-cols-2 gap-2">
                        <input type="date" name="desde" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs" title="Desde">
                        <input type="date" name="hasta" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs" title="Hasta">
                    </div>
                @endif

                <button class="mt-2 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#b3072d] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#8e0626]">
                    <i class="bi bi-file-earmark-pdf"></i> Descargar PDF
                </button>
            </form>
        </div>
    @endforeach
</div>

<div class="mt-8 grid gap-4 md:grid-cols-2">
    <a href="{{ route('dashboard.export') }}" data-no-loader class="rounded-3xl border border-dashed border-slate-300 bg-slate-50 p-5 transition hover:border-brand-300">
        <h3 class="text-sm font-bold text-slate-700"><i class="bi bi-filetype-csv text-[#b3072d]"></i> CSV del dashboard</h3>
        <p class="mt-1 text-xs text-slate-500">Sin cambios: métricas de inteligencia (sin valores monetarios).</p>
    </a>
    <a href="{{ route('reportes.hardware.csv') }}" data-no-loader class="rounded-3xl border border-dashed border-slate-300 bg-slate-50 p-5 transition hover:border-brand-300">
        <h3 class="text-sm font-bold text-slate-700"><i class="bi bi-filetype-csv text-brand-600"></i> CSV de hardware</h3>
        <p class="mt-1 text-xs text-slate-500">Exportación tabular existente del listado de equipos.</p>
    </a>
    @if($esAdmin)
        <a href="{{ route('reportes.auditoria') }}" class="rounded-3xl border border-dashed border-amber-300 bg-amber-50 p-5 transition hover:border-amber-400 md:col-span-2">
            <h3 class="text-sm font-bold text-amber-900"><i class="bi bi-journal-text"></i> Bitácora de auditoría</h3>
            <p class="mt-1 text-xs text-amber-800">Consulta HTML de registros de Auditoria (solo admin). Distinta de la auditoría física futura.</p>
        </a>
    @endif
</div>
@endsection
