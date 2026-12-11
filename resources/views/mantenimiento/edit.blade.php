@extends('layouts.app')

@section('title', 'Editar mantenimiento')
@section('page_title', 'Editar mantenimiento')

@section('content')
<form method="POST" action="{{ route('mant.update', $mantenimiento->mantenimiento_Id) }}" enctype="multipart/form-data" class="mx-auto max-w-4xl">
    @csrf
    @method('PUT')

    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
        <p class="text-sm font-semibold text-slate-600">{{ $mantenimiento->Hw_Serial }} · {{ $mantenimiento->etiquetaEstado() }}</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <label class="block">
                <span class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-slate-500">Tipo</span>
                <select name="tipo" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    <option value="preventivo" @selected(old('tipo', $mantenimiento->tipo) === 'preventivo')>Preventivo</option>
                    <option value="correctivo" @selected(old('tipo', $mantenimiento->tipo) === 'correctivo')>Correctivo</option>
                </select>
            </label>
            <label class="block">
                <span class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-slate-500">Fecha programada</span>
                <input type="date" name="fecha_programada" value="{{ old('fecha_programada', optional($mantenimiento->fecha_programada)->format('Y-m-d')) }}" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
            </label>
            <label class="block">
                <span class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-slate-500">Técnico</span>
                <select name="tecnico_id" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    <option value="">Sin asignar</option>
                    @foreach($tecnicos as $tecnico)
                        <option value="{{ $tecnico->id }}" @selected((string) old('tecnico_id', $mantenimiento->tecnico_id) === (string) $tecnico->id)>{{ $tecnico->nombre }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block">
                <span class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-slate-500">Nuevo técnico</span>
                <input type="text" name="tecnico_nuevo" maxlength="80" value="{{ old('tecnico_nuevo') }}" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
            </label>
            <label class="block">
                <span class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-slate-500">Recibe</span>
                <input type="text" name="mantenimiento_Recibe" maxlength="60" value="{{ old('mantenimiento_Recibe', $mantenimiento->mantenimiento_Recibe) }}" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
            </label>
            <label class="block sm:col-span-2">
                <span class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-slate-500">Diagnóstico</span>
                <textarea name="diagnostico" rows="2" maxlength="2000" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">{{ old('diagnostico', $mantenimiento->diagnostico) }}</textarea>
            </label>
            <label class="block sm:col-span-2">
                <span class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-slate-500">Actividades realizadas</span>
                <textarea name="actividades_realizadas" rows="2" maxlength="2000" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">{{ old('actividades_realizadas', $mantenimiento->actividades_realizadas) }}</textarea>
            </label>
            <label class="flex items-center gap-2 text-sm text-slate-600 sm:col-span-2">
                <input type="checkbox" name="diagnostico_reservado" value="1" @checked(old('diagnostico_reservado', $mantenimiento->diagnostico_reservado))>
                Diagnóstico reservado
            </label>
            <label class="block sm:col-span-2">
                <span class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-slate-500">Observaciones</span>
                <textarea name="mantenimiento_Observaciones" rows="2" maxlength="300" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">{{ old('mantenimiento_Observaciones', $mantenimiento->mantenimiento_Observaciones) }}</textarea>
            </label>
            <label class="block sm:col-span-2">
                <span class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-slate-500">Foto gráfico</span>
                <input type="file" name="fotos[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple class="block w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
            </label>
        </div>
        <div class="mt-5 flex justify-end gap-2">
            <a href="{{ route('mant.show', $mantenimiento->mantenimiento_Id) }}" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-500">Cancelar</a>
            <button class="rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-bold text-white">Guardar</button>
        </div>
    </div>
</form>
@endsection
