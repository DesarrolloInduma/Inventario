@extends('layouts.app')

@section('title', 'Historial de notificaciones')
@section('page_title', 'Historial de notificaciones')

@section('content')
<div class="mb-5 flex flex-wrap items-end justify-between gap-4">
    <div>
        <h2 class="text-2xl font-extrabold tracking-tight text-slate-900">Historial de notificaciones</h2>
        <p class="text-sm text-slate-500">Solo lectura. Registro de envíos de alertas por correo (sin edición ni borrado).</p>
    </div>
    <a href="{{ route('alertas.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
        <i class="bi bi-arrow-left"></i> Volver a alertas
    </a>
</div>

<form method="GET" class="mb-4 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-card sm:grid-cols-2 lg:grid-cols-5">
    <label class="text-xs font-semibold text-slate-500">Tipo
        <input type="text" name="tipo" value="{{ $filtros['tipo'] }}" placeholder="mantenimiento_proximo" class="mt-1 h-10 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 text-sm">
    </label>
    <label class="text-xs font-semibold text-slate-500">Estado
        <select name="estado" class="mt-1 h-10 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 text-sm">
            <option value="">Todos</option>
            @foreach(['enviado','fallido','omitido'] as $est)
                <option value="{{ $est }}" @selected($filtros['estado'] === $est)>{{ ucfirst($est) }}</option>
            @endforeach
        </select>
    </label>
    <label class="text-xs font-semibold text-slate-500">Destinatario
        <input type="text" name="destinatario" value="{{ $filtros['destinatario'] }}" placeholder="@induma.com.co" class="mt-1 h-10 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 text-sm">
    </label>
    <label class="text-xs font-semibold text-slate-500">Activo (serial)
        <input type="text" name="activo" value="{{ $filtros['activo'] }}" class="mt-1 h-10 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 text-sm">
    </label>
    <div class="flex items-end gap-2">
        <button class="h-10 rounded-xl bg-brand-600 px-4 text-sm font-bold text-white hover:bg-brand-700">Filtrar</button>
        <a href="{{ route('alertas.historial') }}" class="grid h-10 place-items-center rounded-xl border border-slate-200 px-3 text-sm text-slate-600">Limpiar</a>
    </div>
</form>

<div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-card">
    <div class="max-h-[min(70vh,720px)] overflow-auto">
        <table class="w-full min-w-[960px] text-left text-sm">
            <thead class="sticky top-0 z-10 bg-slate-900 text-[11px] uppercase tracking-wider text-white">
                <tr>
                    <th class="px-4 py-3">Fecha</th>
                    <th class="px-4 py-3">Tipo</th>
                    <th class="px-4 py-3">Activo</th>
                    <th class="px-4 py-3">Umbral</th>
                    <th class="px-4 py-3">Destinatario</th>
                    <th class="px-4 py-3">Canal</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3">Intentos</th>
                    <th class="px-4 py-3">Error</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($historial as $row)
                    <tr class="hover:bg-brand-50/40">
                        <td class="px-4 py-3 text-slate-600">{{ optional($row->notificado_at ?? $row->created_at)->timezone('America/Bogota')->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-3 font-mono text-xs text-slate-700">{{ $row->tipo }}</td>
                        <td class="px-4 py-3 font-mono text-xs">
                            @if($row->activo_serial)
                                <a href="{{ route('hardware.show', $row->activo_serial) }}" class="font-semibold text-brand-600">{{ $row->activo_serial }}</a>
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $row->umbral }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $row->destinatario }}</td>
                        <td class="px-4 py-3 text-slate-500">{{ $row->canal }}</td>
                        <td class="px-4 py-3">
                            <span @class([
                                'rounded-md px-2 py-0.5 text-[10px] font-bold uppercase',
                                'bg-emerald-100 text-emerald-800' => $row->estado === 'enviado',
                                'bg-red-100 text-red-700' => $row->estado === 'fallido',
                                'bg-slate-100 text-slate-600' => $row->estado === 'omitido',
                            ])>{{ $row->estado }}</span>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $row->intentos }}</td>
                        <td class="max-w-xs truncate px-4 py-3 text-xs text-slate-500" title="{{ $row->error }}">{{ $row->error ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-4 py-10 text-center text-slate-400">Sin notificaciones registradas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-100 px-5 py-3.5 text-sm text-slate-500">{{ $historial->links() }}</div>
</div>
@endsection
