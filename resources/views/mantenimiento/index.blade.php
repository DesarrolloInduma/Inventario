@extends('layouts.app')

@section('title', 'Mantenimientos')
@section('page_title', 'Mantenimientos')

@section('content')
<div class="relative mb-5 overflow-hidden rounded-3xl bg-[#14212b] px-6 py-6 text-white shadow-[0_18px_45px_-25px_rgb(15_23_42/.5)] sm:px-8">
    <div class="induma-grid pointer-events-none absolute inset-0 opacity-50"></div>
    <div class="relative flex flex-wrap items-center gap-4">
        <span class="grid size-12 place-items-center rounded-2xl bg-[#b3072d] text-white shadow-lg shadow-red-950/30"><i class="bi bi-tools text-xl"></i></span>
        <div class="min-w-0 flex-1">
            <p class="text-xs font-bold uppercase tracking-[.24em] text-cyan-300">Continuidad operativa</p>
            <h2 class="mt-1 font-display text-3xl font-bold uppercase tracking-wide">Mantenimientos</h2>
            <p class="mt-1 text-sm text-slate-300">Seguimiento técnico de los activos tecnológicos de INDUMA.</p>
        </div>
        <a href="{{ route('mant.calendario') }}" class="inline-flex items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-4 py-2 text-xs font-bold uppercase tracking-wide text-white">
            <i class="bi bi-calendar3"></i> Calendario
        </a>
    </div>
</div>

<form method="GET" class="mb-4 grid gap-3 rounded-3xl border border-slate-200 bg-white p-4 shadow-card sm:grid-cols-2 xl:grid-cols-5">
    <input type="text" name="q" value="{{ $q }}" placeholder="Buscar serial o responsable"
           class="h-10 rounded-xl border border-slate-200 px-3 text-sm">
    <select name="tipo" class="h-10 rounded-xl border border-slate-200 px-3 text-sm">
        <option value="">Todos los tipos</option>
        <option value="preventivo" @selected($filtros['tipo'] === 'preventivo')>Preventivo</option>
        <option value="correctivo" @selected($filtros['tipo'] === 'correctivo')>Correctivo</option>
    </select>
    <select name="estado" class="h-10 rounded-xl border border-slate-200 px-3 text-sm">
        <option value="">Todos los estados</option>
        @foreach(['programado' => 'Programado', 'en_proceso' => 'En proceso', 'completado' => 'Completado', 'cancelado' => 'Cancelado', 'vencido' => 'Vencido'] as $valor => $etiqueta)
            <option value="{{ $valor }}" @selected($filtros['estado'] === $valor)>{{ $etiqueta }}</option>
        @endforeach
    </select>
    <select name="tecnico" class="h-10 rounded-xl border border-slate-200 px-3 text-sm">
        <option value="">Todos los técnicos</option>
        @foreach($tecnicos as $tecnico)
            <option value="{{ $tecnico->id }}" @selected($filtros['tecnico'] === (string) $tecnico->id)>{{ $tecnico->nombre }}</option>
        @endforeach
    </select>
    <div class="flex gap-2">
        <select name="ubicacion" class="h-10 flex-1 rounded-xl border border-slate-200 px-3 text-sm">
            <option value="">Todas las ubicaciones</option>
            @foreach($ubicaciones as $ubicacion)
                <option value="{{ $ubicacion->UbicacionId }}" @selected($filtros['ubicacion'] === (string) $ubicacion->UbicacionId)>{{ $ubicacion->UbicacionNombre }}</option>
            @endforeach
        </select>
        <button class="rounded-xl bg-brand-600 px-4 text-xs font-bold text-white">Filtrar</button>
    </div>
</form>

<div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-card">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[860px] text-left text-sm">
            <thead>
                <tr class="border-b border-slate-800 bg-[#14212b] text-[11px] uppercase tracking-wider text-white">
                    @foreach(['ID', 'Equipo', 'Tipo', 'Estado', 'Programada', 'Técnico', 'Recibe'] as $h)
                        <th class="px-5 py-3.5 font-semibold">{{ $h }}</th>
                    @endforeach
                    <th class="px-5 py-3.5 text-right font-semibold">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-50">
                @forelse($mantenimientos as $m)
                    @php($visible = $m->estadoVisible())
                    <tr class="transition hover:bg-brand-50/40">
                        <td class="px-5 py-3.5 font-mono text-xs font-bold text-slate-400">#{{ $m->mantenimiento_Id }}</td>
                        <td class="px-5 py-3.5"><span class="rounded-lg bg-slate-100 px-2 py-1 font-mono text-xs font-semibold text-slate-600">{{ $m->Hw_Serial ?? '—' }}</span></td>
                        <td class="px-5 py-3.5 text-slate-500">{{ $m->tipo === 'correctivo' ? 'Correctivo' : 'Preventivo' }}</td>
                        <td class="px-5 py-3.5">
                            <span class="rounded-full px-2 py-0.5 text-[11px] font-bold
                                {{ $visible === 'vencido' ? 'bg-red-100 text-red-700' : ($visible === 'completado' ? 'bg-emerald-50 text-emerald-700' : ($visible === 'en_proceso' ? 'bg-amber-50 text-amber-800' : ($visible === 'cancelado' ? 'bg-slate-100 text-slate-600' : 'bg-sky-50 text-sky-700'))) }}">
                                {{ $m->etiquetaEstado() }}
                            </span>
                        </td>
                        <td class="px-5 py-3.5 font-semibold text-slate-600">{{ optional($m->fecha_programada ?? $m->mantenimiento_fecha)->format('d/m/Y') }}</td>
                        <td class="px-5 py-3.5 text-slate-500">{{ $m->tecnico->nombre ?? $m->mantenimiento_Realiza ?? '—' }}</td>
                        <td class="px-5 py-3.5 text-slate-500">{{ $m->mantenimiento_Recibe ?? '—' }}</td>
                        <td class="px-5 py-3.5">
                            <div class="flex items-center justify-end gap-1.5">
                                <a href="{{ route('mant.pdf', $m->mantenimiento_Id) }}" title="Descargar PDF" data-no-loader
                                   class="inline-flex items-center gap-1 rounded-lg bg-red-600 px-2.5 py-1.5 text-[11px] font-bold text-white"><i class="bi bi-filetype-pdf text-sm"></i><span class="hidden sm:inline">PDF</span></a>
                                <a href="{{ route('mant.show', $m->mantenimiento_Id) }}" title="Ver detalle"
                                   class="inline-grid size-8 place-items-center rounded-lg bg-brand-600 text-white"><i class="bi bi-chevron-right"></i></a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-empty-state icono="bi-tools" texto="{{ $q !== '' ? 'Sin resultados.' : 'Los mantenimientos se registran desde el detalle de cada equipo.' }}" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-100 px-6 py-3.5 text-sm text-slate-500">{{ $mantenimientos->links() }}</div>
</div>
@endsection
