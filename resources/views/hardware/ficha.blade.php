@extends('layouts.app')

@section('title', 'Ficha '.$hardware->Hw_Serial)
@section('page_title', 'Ficha del equipo')

@section('content')
<div class="mx-auto max-w-2xl space-y-5">
    <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-card">
        <div class="bg-gradient-to-r from-brand-700 to-slate-900 px-6 py-6 text-white">
            <p class="font-mono text-xs font-semibold tracking-wider text-brand-200">{{ $hardware->Hw_Serial }}</p>
            <h2 class="mt-1 text-xl font-extrabold">{{ $hardware->Hw_Nombre }}</h2>
            <p class="mt-2 text-sm text-white/80">
                {{ $hardware->Activo ? 'Activo' : 'Inactivo' }}
                · {{ $hardware->tipo->Nombre ?? 'Sin tipo' }}
            </p>
        </div>
        <dl class="divide-y divide-slate-50 px-6">
            @foreach([
                ['Marca / Modelo', trim(($hardware->modelo?->marca?->Nombre ?? '').' '.($hardware->modelo?->Nombre ?? ''))],
                ['Usuario', $hardware->usuarioInv?->UsuarioInvNombre],
                ['Área', $hardware->usuarioInv?->UsuarioInvArea],
                ['Ubicación', $hardware->ubicacion?->UbicacionNombre],
                ['Propietario', $hardware->propietario?->Nombre],
                ['Estado físico', $hardware->Hw_Estado],
                ['Fin de garantía', $hardware->Hw_FechaFinGarantia?->format('d/m/Y')],
            ] as [$label, $valor])
                <div class="flex items-center justify-between gap-4 py-3">
                    <dt class="text-sm text-slate-400">{{ $label }}</dt>
                    <dd class="text-right text-sm font-semibold text-slate-700">{{ $valor ?: '—' }}</dd>
                </div>
            @endforeach
        </dl>
        <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-400">
            Ficha segura: no incluye fechas de entrega ni de ingreso al inventario.
        </p>
    </div>
    <div class="flex flex-wrap gap-3">
        <a href="{{ route('hardware.show', $hardware->Hw_Serial) }}" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-bold text-white hover:bg-brand-700">Ver detalle completo</a>
        <a href="{{ route('hardware.etiqueta', $hardware->Hw_Serial) }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Etiqueta QR</a>
    </div>
</div>
@endsection