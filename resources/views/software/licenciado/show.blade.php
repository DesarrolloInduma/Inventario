@extends('layouts.app')

@section('title', 'Software #' . $software->Software_Id)
@section('page_title', 'Detalle de software licenciado')

@section('content')
<div class="mx-auto max-w-6xl">
    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-emerald-600 via-teal-700 to-slate-900 px-6 py-7 shadow-card sm:px-8">
        <div class="relative flex flex-wrap items-center gap-4">
            <span class="grid size-14 place-items-center rounded-2xl bg-white/10 text-white ring-1 ring-white/20"><i class="bi bi-key text-2xl"></i></span>
            <div class="min-w-0 flex-1">
                <p class="text-xs font-semibold text-emerald-200">{{ $software->tipoSoftware->Soft_Tipo_Nombre ?? '—' }} · {{ $software->Software_Tip_Licenciamiento ?? 'sin tipo' }}</p>
                <h2 class="truncate text-xl font-extrabold tracking-tight text-white">{{ $software->Software_Nombre ?? '(sin nombre)' }}</h2>
                <p class="text-sm text-slate-300">Versión {{ $software->Software_Version ?? '?' }} · {{ $software->licencias->count() }} licencia(s) · {{ $software->instalaciones->count() }} instalación(es)</p>
            </div>
            @if(auth()->user()->esAdmin())
                <a href="{{ route('softlic.edit', $software->Software_Id) }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2 text-sm font-bold text-white"><i class="bi bi-pencil"></i> Editar producto</a>
                <form method="POST" action="{{ route('softlic.destroy', $software->Software_Id) }}" data-confirm="¿Eliminar este software y sus licencias sin instalaciones?">
                    @csrf @method('DELETE')
                    <button class="inline-flex items-center gap-2 rounded-xl bg-red-500/15 px-4 py-2 text-sm font-semibold text-red-100 ring-1 ring-red-400/30"><i class="bi bi-trash3"></i> Eliminar</button>
                </form>
            @endif
        </div>
    </div>

    @error('licencia')
        <div class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $message }}</div>
    @enderror
    @error('software')
        <div class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $message }}</div>
    @enderror

    <div class="mt-5 grid gap-5 lg:grid-cols-5">
        <div class="lg:col-span-3 space-y-5">
            <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-card">
                <header class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <h3 class="text-sm font-bold text-slate-700"><i class="bi bi-journal-text text-brand-500"></i> Licencias (historial)</h3>
                </header>
                <ul class="divide-y divide-slate-50 px-6">
                    @forelse($software->licencias as $lic)
                        @php($estado = $estados->estado($lic))
                        @php($usados = $lic->instalaciones->count())
                        <li class="py-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-bold text-slate-800">Licencia #{{ $lic->id }} · {{ $lic->tipo_licencia ?: '—' }} · {{ $lic->version ?: 's/v' }}</p>
                                    <p class="mt-1 text-xs text-slate-500">
                                        {{ $lic->fecha_inicio?->format('d/m/Y') ?? 'sin inicio' }}
                                        →
                                        {{ $lic->fecha_vencimiento?->format('d/m/Y') ?? 'perpetua' }}
                                        · puestos {{ $usados }}{{ $lic->puestos_autorizados !== null ? '/'.$lic->puestos_autorizados : '' }}
                                        @if($lic->enExceso()) <span class="font-bold text-red-600">exceso</span> @endif
                                    </p>
                                    <span class="mt-2 inline-flex rounded-full px-2 py-0.5 text-[11px] font-bold
                                        {{ $estado === 'vencida' ? 'bg-red-50 text-red-700' : ($estado === 'por_vencer' ? 'bg-amber-50 text-amber-800' : ($estado === 'perpetua' ? 'bg-slate-100 text-slate-600' : 'bg-emerald-50 text-emerald-700')) }}">
                                        {{ $estados->etiqueta($estado) }}
                                    </span>
                                </div>
                                <div class="flex flex-wrap gap-1">
                                    @if(auth()->user()->esAdmin())
                                        @if($claveReveladaId == $lic->id)
                                            <code class="rounded-lg bg-slate-900 px-2 py-1 font-mono text-xs text-emerald-300">{{ $claveReveladaValor ?: '(vacía)' }}</code>
                                        @else
                                            <form method="POST" action="{{ route('softlic.licencias.revelar', [$software->Software_Id, $lic->id]) }}">
                                                @csrf
                                                <button class="rounded-lg bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-200">Mostrar clave</button>
                                            </form>
                                        @endif
                                        @if($lic->documento_path)
                                            <a href="{{ route('softlic.licencias.documento', [$software->Software_Id, $lic->id]) }}" class="rounded-lg bg-sky-50 px-2 py-1 text-xs font-semibold text-sky-700">Documento</a>
                                        @endif
                                        <form method="POST" action="{{ route('softlic.licencias.destroy', [$software->Software_Id, $lic->id]) }}" data-confirm="¿Eliminar licencia #{{ $lic->id }}?">
                                            @csrf @method('DELETE')
                                            <button class="rounded-lg bg-red-50 px-2 py-1 text-xs font-semibold text-red-600">Eliminar</button>
                                        </form>
                                    @else
                                        <span class="text-xs text-slate-400">Clave y documento ocultos</span>
                                    @endif
                                </div>
                            </div>
                            @if($lic->observaciones)
                                <p class="mt-2 text-xs text-slate-500">{{ $lic->observaciones }}</p>
                            @endif
                        </li>
                    @empty
                        <li class="py-8 text-center text-sm text-slate-400">Sin licencias registradas.</li>
                    @endforelse
                </ul>
            </div>

            <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-card">
                <header class="border-b border-slate-100 px-6 py-4">
                    <h3 class="text-sm font-bold text-slate-700"><i class="bi bi-pc-display text-brand-500"></i> Instalaciones</h3>
                </header>
                <ul class="divide-y divide-slate-50 px-6">
                    @forelse($software->instalaciones as $inst)
                        <li class="flex items-center justify-between gap-3 py-3.5">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-slate-700">
                                    {{ $inst->Hw_Serial ?: 'Sin equipo' }}
                                    @if(!$inst->licencia_id)
                                        <span class="ml-1 text-xs font-bold text-amber-700">sin licencia</span>
                                    @else
                                        <span class="ml-1 text-xs text-slate-400">lic #{{ $inst->licencia_id }}</span>
                                    @endif
                                </p>
                                <p class="text-xs text-slate-400">{{ $inst->hardware->Hw_Nombre ?? '' }} · {{ $inst->usuarioInv->UsuarioInvNombre ?? 'Sin usuario' }}</p>
                            </div>
                            @if(auth()->user()->esAdmin())
                                <form method="POST" action="{{ route('softlic.instalaciones.destroy', [$software->Software_Id, $inst->id]) }}" data-confirm="¿Eliminar instalación?">
                                    @csrf @method('DELETE')
                                    <button class="grid size-8 place-items-center rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600"><i class="bi bi-x-lg text-xs"></i></button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="py-8 text-center text-sm text-slate-400">Sin instalaciones.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        @if(auth()->user()->esAdmin())
            <div class="lg:col-span-2 space-y-5">
                <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
                    <h3 class="text-sm font-bold text-slate-700">Nueva licencia / renovación</h3>
                    <p class="mt-1 text-xs text-slate-400">No sobrescribe licencias anteriores.</p>
                    <form method="POST" action="{{ route('softlic.licencias.store', $software->Software_Id) }}" enctype="multipart/form-data" class="mt-4 space-y-3">
                        @csrf
                        <input type="text" name="version" placeholder="Versión" value="{{ old('version', $software->Software_Version) }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                        <input type="text" name="tipo_licencia" placeholder="Tipo de licencia" value="{{ old('tipo_licencia', $software->Software_Tip_Licenciamiento) }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                        <div class="grid grid-cols-2 gap-2">
                            <input type="date" name="fecha_inicio" value="{{ old('fecha_inicio') }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                            <input type="date" name="fecha_vencimiento" value="{{ old('fecha_vencimiento') }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" title="Vacío = perpetua">
                        </div>
                        <input type="number" min="0" name="puestos_autorizados" placeholder="Puestos autorizados" value="{{ old('puestos_autorizados', $software->Software_Cantidad) }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                        <input type="text" name="proveedor" placeholder="Proveedor" value="{{ old('proveedor') }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                        <input type="password" name="clave" placeholder="Clave (se cifra)" autocomplete="new-password" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                        <textarea name="observaciones" rows="2" placeholder="Observaciones" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">{{ old('observaciones') }}</textarea>
                        <input type="file" name="documento" class="w-full text-xs">
                        <button class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Guardar licencia</button>
                    </form>
                </div>

                <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
                    <h3 class="text-sm font-bold text-slate-700">Registrar instalación</h3>
                    <form method="POST" action="{{ route('softlic.instalaciones.store', $software->Software_Id) }}" class="mt-4 space-y-3">
                        @csrf
                        <select name="licencia_id" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                            <option value="">Sin licencia relacionada</option>
                            @foreach($software->licencias as $lic)
                                <option value="{{ $lic->id }}">#{{ $lic->id }} · {{ $estados->etiqueta($estados->estado($lic)) }}</option>
                            @endforeach
                        </select>
                        <select name="Hw_Serial" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                            <option value="">Sin equipo</option>
                            @foreach($equipos as $eq)
                                <option value="{{ $eq->Hw_Serial }}">{{ $eq->Hw_Serial }} · {{ $eq->Hw_Nombre }}</option>
                            @endforeach
                        </select>
                        <select name="UsuarioInvID" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                            <option value="">Sin usuario</option>
                            @foreach($usuarios as $u)
                                <option value="{{ $u->UsuarioInvID }}">{{ $u->UsuarioInvNombre }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="notas" maxlength="300" placeholder="Notas" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                        <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-brand-700">Guardar instalación</button>
                    </form>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
