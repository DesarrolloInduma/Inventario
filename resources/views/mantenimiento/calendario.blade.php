@extends('layouts.app')

@section('title', 'Calendario de mantenimientos')
@section('page_title', 'Calendario de mantenimientos')

@section('content')
<div class="mb-4 flex flex-wrap items-center gap-3">
    <a href="{{ route('mant.calendario', array_filter(array_merge($filtros, ['mes' => $anterior]))) }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-600">Mes anterior</a>
    <h2 class="text-lg font-extrabold capitalize text-slate-800">{{ $inicio->locale('es')->translatedFormat('F Y') }}</h2>
    <a href="{{ route('mant.calendario', array_filter(array_merge($filtros, ['mes' => $siguiente]))) }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-600">Mes siguiente</a>
    <a href="{{ route('mant.index') }}" class="ml-auto text-sm font-semibold text-brand-600">Ver listado</a>
</div>

<form method="GET" class="mb-4 grid gap-3 rounded-3xl border border-slate-200 bg-white p-4 shadow-card sm:grid-cols-2 xl:grid-cols-5">
    <input type="hidden" name="mes" value="{{ $mes }}">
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
    <select name="ubicacion" class="h-10 rounded-xl border border-slate-200 px-3 text-sm">
        <option value="">Todas las ubicaciones</option>
        @foreach($ubicaciones as $ubicacion)
            <option value="{{ $ubicacion->UbicacionId }}" @selected($filtros['ubicacion'] === (string) $ubicacion->UbicacionId)>{{ $ubicacion->UbicacionNombre }}</option>
        @endforeach
    </select>
    <button class="h-10 rounded-xl bg-brand-600 px-4 text-xs font-bold text-white">Filtrar</button>
</form>

<div class="mb-3 flex flex-wrap gap-2 text-[11px] font-bold">
    <span class="rounded-full bg-sky-100 px-2 py-1 text-sky-800">Programado</span>
    <span class="rounded-full bg-amber-100 px-2 py-1 text-amber-800">En proceso</span>
    <span class="rounded-full bg-emerald-100 px-2 py-1 text-emerald-800">Completado</span>
    <span class="rounded-full bg-slate-200 px-2 py-1 text-slate-700">Cancelado</span>
    <span class="rounded-full bg-red-100 px-2 py-1 text-red-700">Vencido</span>
</div>

<div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-card">
    <div class="grid grid-cols-7 border-b border-slate-100 bg-slate-50 text-center text-[11px] font-bold uppercase tracking-wide text-slate-400">
        @foreach(['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $dia)
            <div class="px-2 py-2">{{ $dia }}</div>
        @endforeach
    </div>
    @foreach($semanas as $semana)
        <div class="grid grid-cols-7 border-b border-slate-50">
            @foreach($semana as $celda)
                <div class="min-h-28 border-r border-slate-50 p-1.5 {{ $celda['enMes'] ? 'bg-white' : 'bg-slate-50' }} {{ $celda['fecha']->isToday() ? 'ring-1 ring-inset ring-brand-300' : '' }}">
                    <p class="mb-1 text-[11px] font-bold {{ $celda['enMes'] ? 'text-slate-500' : 'text-slate-300' }}">{{ $celda['fecha']->day }}</p>
                    <div class="space-y-1">
                        @foreach($celda['items'] as $item)
                            @php($visible = $item->estadoVisible())
                            <a href="{{ route('mant.show', $item->mantenimiento_Id) }}"
                               class="block truncate rounded-md px-1.5 py-0.5 text-[10px] font-bold
                               {{ $visible === 'vencido' ? 'bg-red-100 text-red-700' : ($visible === 'completado' ? 'bg-emerald-100 text-emerald-800' : ($visible === 'en_proceso' ? 'bg-amber-100 text-amber-800' : ($visible === 'cancelado' ? 'bg-slate-200 text-slate-700' : 'bg-sky-100 text-sky-800'))) }}">
                                {{ $item->Hw_Serial }}
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach
</div>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('[data-hoy]').forEach(function () {});
</script>
@endpush
