@extends('layouts.app')

@section('title', 'Importar inventario')

@section('page_title', 'Importar inventario')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="grid size-11 place-items-center rounded-2xl bg-brand-600 text-white shadow-lg shadow-brand-600/25">
                <i class="bi bi-file-earmark-excel text-xl"></i>
            </span>
            <div>
                <h2 class="text-2xl font-extrabold tracking-tight text-slate-900">Cargar Excel de inventario</h2>
                <p class="text-sm text-slate-500">Sube un .xlsx / .xlsm con el inventario registrado. Se hace upsert por serial y se crean catálogos faltantes cuando es seguro.</p>
            </div>
        </div>
        <a href="{{ route('hardware.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
            <i class="bi bi-arrow-left"></i> Volver a computadores
        </a>
    </div>

    @if(session('ok'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('ok') }}</div>
    @endif

    <form method="POST" action="{{ route('import.store') }}" enctype="multipart/form-data" class="space-y-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
        @csrf
        <div>
            <label class="mb-1.5 block text-sm font-bold text-slate-700">Archivo Excel</label>
            <input type="file" name="archivo" accept=".xlsx,.xlsm,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel.sheet.macroEnabled.12"
                   class="block w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm file:mr-4 file:rounded-lg file:border-0 file:bg-brand-600 file:px-3 file:py-2 file:text-sm file:font-bold file:text-white hover:file:bg-brand-700">
            @error('archivo')
                <p class="mt-1.5 text-sm font-semibold text-red-600">{{ $message }}</p>
            @enderror
            <p class="mt-2 text-xs text-slate-500">Máx. 10 MB. Se leen todas las hojas. Encabezados en español flexibles (Serial, Marca, Modelo, Procesador, RAM, Usuario, Área, Fechas…).</p>
        </div>

        <div class="rounded-2xl border border-slate-100 bg-slate-50 p-4 text-sm text-slate-600">
            <p class="font-bold text-slate-800">Reglas de negocio aplicadas</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                <li>Sin valores de compra/venta (columnas de precio se ignoran).</li>
                <li>Correos se normalizan a dominio <code>@induma.com.co</code>.</li>
                <li>Essential 15 → modelo Acer (no marca).</li>
                <li><strong>Fecha de entrega</strong> = día del préstamo (<code>Hw_FechaEntrega</code>).</li>
                <li><strong>Fecha de ingreso</strong> al inventario es campo aparte (<code>Hw_FechaIngresoInventario</code>).</li>
            </ul>
        </div>

        <div class="flex flex-wrap gap-3">
            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-brand-700">
                <i class="bi bi-upload"></i> Importar
            </button>
        </div>
    </form>

    @php($report = session('import_report'))
    @if(is_array($report))
        <div class="space-y-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
            <h3 class="text-lg font-extrabold text-slate-900">Resultado de la importación</h3>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div class="rounded-2xl bg-emerald-50 px-4 py-3"><p class="text-xs font-bold uppercase text-emerald-700">Creados</p><p class="text-2xl font-extrabold text-emerald-900">{{ $report['created'] }}</p></div>
                <div class="rounded-2xl bg-sky-50 px-4 py-3"><p class="text-xs font-bold uppercase text-sky-700">Actualizados</p><p class="text-2xl font-extrabold text-sky-900">{{ $report['updated'] }}</p></div>
                <div class="rounded-2xl bg-amber-50 px-4 py-3"><p class="text-xs font-bold uppercase text-amber-700">Omitidos</p><p class="text-2xl font-extrabold text-amber-900">{{ count($report['skipped'] ?? []) }}</p></div>
                <div class="rounded-2xl bg-red-50 px-4 py-3"><p class="text-xs font-bold uppercase text-red-700">Errores</p><p class="text-2xl font-extrabold text-red-900">{{ count($report['errors'] ?? []) }}</p></div>
                <div class="rounded-2xl bg-slate-100 px-4 py-3"><p class="text-xs font-bold uppercase text-slate-600">Observaciones</p><p class="text-2xl font-extrabold text-slate-900">{{ $report['observations'] ?? 0 }}</p></div>
            </div>

            @if(!empty($report['mapped_headers']))
                <div>
                    <p class="mb-2 text-sm font-bold text-slate-800">Encabezados mapeados</p>
                    <div class="overflow-auto rounded-xl border border-slate-100">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-slate-900 text-xs uppercase text-white"><tr><th class="px-3 py-2">Columna Excel</th><th class="px-3 py-2">Campo</th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($report['mapped_headers'] as $excel => $field)
                                    <tr><td class="px-3 py-2 font-medium text-slate-700">{{ $excel }}</td><td class="px-3 py-2 font-mono text-xs text-slate-500">{{ $field }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if(!empty($report['unmapped_headers']))
                <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <p class="font-bold">Encabezados no mapeados</p>
                    <p class="mt-1">{{ implode(', ', $report['unmapped_headers']) }}</p>
                </div>
            @endif

            @if(!empty($report['errors']))
                <div>
                    <p class="mb-2 text-sm font-bold text-red-700">Errores (máx. 50)</p>
                    <ul class="max-h-64 space-y-1 overflow-auto rounded-xl border border-red-100 bg-red-50 p-3 text-sm text-red-800">
                        @foreach(array_slice($report['errors'], 0, 50) as $err)
                            <li>{{ $err['sheet'] }} · fila {{ $err['row'] }}@if(!empty($err['serial'])) · {{ $err['serial'] }}@endif: {{ $err['message'] }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if(!empty($report['skipped']))
                <div>
                    <p class="mb-2 text-sm font-bold text-amber-800">Omitidos (máx. 50)</p>
                    <ul class="max-h-48 space-y-1 overflow-auto rounded-xl border border-amber-100 bg-amber-50 p-3 text-sm text-amber-900">
                        @foreach(array_slice($report['skipped'], 0, 50) as $skip)
                            <li>{{ $skip['sheet'] }} · fila {{ $skip['row'] }}: {{ $skip['reason'] }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    @endif
</div>
@endsection
