@extends('layouts.app')
@section('title', 'Reporte de hardware')
@section('page_title', 'Reporte de hardware')
@section('content')
<div class="mb-4 flex flex-wrap items-end gap-3">
    <form method="GET" class="flex flex-1 flex-wrap items-end gap-3">
        <label class="min-w-[12rem] flex-1 text-xs font-semibold text-slate-500">
            Buscar
            <input name="q" value="{{ $q }}" placeholder="Serial o nombre..." class="mt-1 h-10 w-full rounded-xl border border-slate-200 bg-white px-4 text-sm shadow-card">
        </label>
        <label class="text-xs font-semibold text-slate-500">
            Estado
            <select name="activo" class="mt-1 h-10 rounded-xl border border-slate-200 bg-white px-3 text-sm shadow-card">
                <option value="">Todos</option>
                <option value="1" @selected($activo === '1')>Activos</option>
                <option value="0" @selected($activo === '0')>Inactivos</option>
            </select>
        </label>
        <label class="text-xs font-semibold text-slate-500">
            Ubicación
            <select name="ubicacion" class="mt-1 h-10 min-w-[10rem] rounded-xl border border-slate-200 bg-white px-3 text-sm shadow-card">
                <option value="">Todas</option>
                @foreach($ubicaciones as $u)
                    <option value="{{ $u->UbicacionId }}" @selected((string) $ubicacionId === (string) $u->UbicacionId)>{{ $u->UbicacionNombre }}</option>
                @endforeach
            </select>
        </label>
        <button class="h-10 rounded-xl bg-slate-800 px-4 text-sm font-bold text-white hover:bg-slate-900">Filtrar</button>
    </form>
    <a href="{{ route('reportes.hardware.csv', request()->query()) }}" data-no-loader
       class="inline-flex h-10 items-center gap-2 rounded-xl bg-[#b3072d] px-4 text-sm font-bold text-white hover:bg-[#7f0624]">
        <i class="bi bi-download"></i> CSV
    </a>
</div>
<div class="overflow-x-auto rounded-3xl border border-slate-200 bg-white shadow-card">
    <table class="w-full min-w-[900px] text-left text-sm">
        <thead class="border-b border-slate-100 bg-slate-50 text-xs uppercase text-slate-400">
            <tr>
                <th class="px-5 py-3">Serial</th>
                <th class="px-5 py-3">Equipo</th>
                <th class="px-5 py-3">Tipo</th>
                <th class="px-5 py-3">Modelo</th>
                <th class="px-5 py-3">Usuario</th>
                <th class="px-5 py-3">Ubicación</th>
                <th class="px-5 py-3">Estado</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-50">
            @forelse($hardware as $equipo)
                <tr class="hover:bg-red-50/40">
                    <td class="px-5 py-3 font-mono text-xs">{{ $equipo->Hw_Serial }}</td>
                    <td class="px-5 py-3 font-semibold">{{ $equipo->Hw_Nombre }}</td>
                    <td class="px-5 py-3">{{ $equipo->tipo->Nombre ?? '—' }}</td>
                    <td class="px-5 py-3">{{ $equipo->modelo->Nombre ?? '—' }}</td>
                    <td class="px-5 py-3">{{ $equipo->usuarioInv->UsuarioInvNombre ?? '—' }}</td>
                    <td class="px-5 py-3">{{ $equipo->ubicacion->UbicacionNombre ?? '—' }}</td>
                    <td class="px-5 py-3">{{ $equipo->Activo ? 'Activo' : 'Inactivo' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-5 py-8 text-center text-slate-400">Sin resultados para los filtros aplicados.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
