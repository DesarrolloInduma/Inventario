@extends('layouts.app')

@php($titulosModulo = ['computadores' => 'Computadores', 'impresoras' => 'Impresoras', 'camaras' => 'Cámaras'])
@php($rutasCrear = ['computadores' => 'hardware.create', 'impresoras' => 'impresoras.create', 'camaras' => 'camaras.create'])
@php($iconosModulo = ['computadores' => 'bi-pc-display', 'impresoras' => 'bi-printer', 'camaras' => 'bi-camera-video'])
@php($tituloModulo = $titulosModulo[$modulo])

@section('title', $tituloModulo)

@section('page_title', $tituloModulo)

@section('content')
@php($borradoMasivoActivo = (string) config('hardware.bulk_delete_password', '') !== '')
@php($serialesPrevios = auth()->user()->esAdmin() && $errors->has('bulk_password') ? array_values(array_filter((array) old('seriales', []), 'is_string')) : [])
<div x-data="{
        q: '',
        seleccion: 0,
        seriales: [],
        mostrarBorrado: {{ $serialesPrevios !== [] ? 'true' : 'false' }},
        init() {
            const previos = @js($serialesPrevios);
            document.querySelectorAll('[data-etiqueta]').forEach((c) => { if (previos.includes(c.value)) c.checked = true; });
            this.sincronizarSeleccion();
        },
        sincronizarSeleccion() {
            this.seriales = [...document.querySelectorAll('[data-etiqueta]:checked')].map((c) => c.value);
            this.seleccion = this.seriales.length;
            if (this.seleccion === 0) this.mostrarBorrado = false;
        },
        abrirBorradoMasivo() {
            this.sincronizarSeleccion();
            if (this.seleccion < 1) return;
            this.mostrarBorrado = true;
            setTimeout(() => this.$refs.confirmar?.focus(), 50);
        }
     }" x-effect="$refs.rows && $refs.rows.querySelectorAll('tr[data-row]').forEach(row => row.hidden = !!q && !row.textContent.toLowerCase().includes(q.toLowerCase()))">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
        <div>
            <div class="flex items-center gap-3"><span class="grid size-11 place-items-center rounded-2xl bg-brand-600 text-white shadow-lg shadow-brand-600/25"><i class="bi {{ $iconosModulo[$modulo] }} text-xl"></i></span><div><h2 class="text-2xl font-extrabold tracking-tight text-slate-900">{{ $tituloModulo }}</h2><p class="text-sm text-slate-500">Consulta y administra {{ in_array($modulo, ['computadores'], true) ? 'los ' : 'las ' }}{{ strtolower($tituloModulo) }} registrados.</p></div></div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($modulo === 'computadores' && auth()->user()->esAdmin())
                <a href="{{ route('import.create') }}" class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm font-bold text-emerald-800 transition hover:bg-emerald-100"><i class="bi bi-file-earmark-excel"></i>Importar Excel</a>
            @endif
            <a href="{{ route($rutasCrear[$modulo]) }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm shadow-brand-600/25 transition hover:bg-brand-700"><i class="bi bi-plus-lg"></i>{{ ['computadores' => 'Nuevo computador', 'impresoras' => 'Nueva impresora', 'camaras' => 'Nueva cámara'][$modulo] }}</a>
        </div>
    </div>

    <div class="mb-4 flex flex-wrap items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-card">
        <label class="relative min-w-[240px] flex-1 sm:max-w-md"><i class="bi bi-search pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm text-slate-400"></i><input type="search" x-model.debounce.150ms="q" placeholder="Buscar serial, equipo, usuario..." class="h-10 w-full rounded-xl border border-slate-200 bg-slate-50 pl-9 pr-4 text-sm outline-none transition focus:border-brand-400 focus:bg-white focus:ring-4 focus:ring-brand-500/10"></label>
        <form method="GET" class="relative min-w-[240px] flex-1 sm:max-w-md"><i class="bi bi-database-search pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm text-slate-400"></i><input type="search" name="q" value="{{ $q }}" placeholder="Buscar serial, nombre, área o correo..." class="h-10 w-full rounded-xl border border-slate-200 bg-slate-50 pl-9 pr-4 text-sm outline-none transition focus:border-brand-400 focus:bg-white focus:ring-4 focus:ring-brand-500/10"></form>
        <span class="rounded-full bg-brand-50 px-3 py-1.5 text-xs font-bold text-brand-700">{{ $hardware->total() }} equipo(s)</span>
        <button type="button" @click="if (seleccion > 0) $refs.etiquetas.requestSubmit()" :disabled="seleccion === 0" class="ml-auto inline-flex items-center gap-2 rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-40"><i class="bi bi-qr-code"></i>Imprimir etiquetas (<span x-text="seleccion">0</span>)</button>
        @if(auth()->user()->esAdmin() && $borradoMasivoActivo)
            <button type="button"
                    @click="abrirBorradoMasivo()"
                    :disabled="seleccion === 0"
                    class="inline-flex items-center gap-2 rounded-xl bg-red-600 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-red-500 disabled:cursor-not-allowed disabled:opacity-40">
                <i class="bi bi-trash3"></i>Eliminar (<span x-text="seleccion">0</span>)
            </button>
        @endif
    </div>

    @if(auth()->user()->esAdmin() && $borradoMasivoActivo)
        <form id="form-bulk-delete" method="POST" action="{{ route('hardware.force-destroy-bulk') }}"
              data-confirm="Se borrarán de forma permanente los equipos seleccionados. No se puede deshacer."
              :data-confirm="'Se borrarán de forma permanente ' + seleccion + ' equipo(s). No se puede deshacer.'"
              class="mb-4 flex flex-wrap items-end gap-3 rounded-2xl border border-red-200 bg-red-50 p-4"
              x-ref="bulkDelete"
              :style="mostrarBorrado ? '' : 'display: none'"
              x-cloak>
            @csrf @method('DELETE')
            <template x-for="serial in seriales" :key="serial">
                <input type="hidden" name="seriales[]" :value="serial">
            </template>
            <p class="w-full break-words text-sm text-red-900">
                Se eliminarán definitivamente <strong x-text="seleccion"></strong> equipo(s):
                <span class="font-mono text-xs" x-text="seriales.join(', ')"></span>
            </p>
            <div class="min-w-[12rem] flex-1">
                <label for="bulk-password" class="mb-1 block text-[11px] font-bold uppercase tracking-wide text-red-800">Contraseña especial</label>
                <input id="bulk-password" type="password" name="bulk_password" x-ref="confirmar" required maxlength="200" placeholder="Ingrese la contraseña" autocomplete="new-password"
                       class="h-10 w-full rounded-xl border border-red-200 bg-white px-3 text-sm text-slate-800 outline-none focus:border-red-400 focus:ring-4 focus:ring-red-500/10">
                @error('bulk_password')
                    <p class="mt-1 text-xs text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div class="min-w-[12rem] flex-1">
                <label class="mb-1 block text-[11px] font-bold uppercase tracking-wide text-red-800">Motivo (opc.)</label>
                <input type="text" name="motivo" maxlength="300" value="{{ old('motivo') }}" placeholder="Motivo del borrado"
                       class="h-10 w-full rounded-xl border border-red-200 bg-white px-3 text-sm text-slate-800 outline-none focus:border-red-400 focus:ring-4 focus:ring-red-500/10">
            </div>
            <button type="submit" class="inline-flex h-10 items-center gap-2 rounded-xl bg-red-600 px-4 text-sm font-bold text-white hover:bg-red-500">
                <i class="bi bi-trash3"></i>Confirmar borrado
            </button>
            <button type="button" @click="mostrarBorrado = false" class="inline-flex h-10 items-center rounded-xl border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-600 hover:bg-slate-50">
                Cancelar
            </button>
        </form>
    @endif

    <form id="form-etiquetas" x-ref="etiquetas" method="GET" action="{{ route('hardware.etiquetas') }}" class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-card">
        <div class="max-h-[min(62vh,620px)] overflow-auto">
            <table class="w-full min-w-[1120px] text-left text-sm">
                <thead class="sticky top-0 z-10 bg-slate-900 text-[11px] uppercase tracking-wider text-white">
                    <tr><th class="px-4 py-3.5"><input type="checkbox" title="Seleccionar esta página" @change="document.querySelectorAll('[data-etiqueta]').forEach(c => { if (!c.closest('tr').hidden) c.checked = $el.checked }); sincronizarSeleccion()"></th><th class="px-4 py-3.5">Acciones</th><th class="px-4 py-3.5">Serial</th><th class="px-4 py-3.5">Nombre equipo</th><th class="px-4 py-3.5">Tipo</th><th class="px-4 py-3.5">Usuario</th><th class="px-4 py-3.5">Cargo</th><th class="px-4 py-3.5">Área</th><th class="px-4 py-3.5">Correo</th><th class="px-4 py-3.5">Ubicación</th>@if(auth()->user()->esAdmin())<th class="px-4 py-3.5">Fecha de entrega</th>@endif</tr>
                </thead>
                <tbody x-ref="rows" class="divide-y divide-slate-100">
                    @forelse($hardware as $eq)
                        <tr data-row class="group transition hover:bg-brand-50/40">
                            <td class="px-4 py-3.5"><input type="checkbox" name="seriales[]" value="{{ $eq->Hw_Serial }}" data-etiqueta @change="sincronizarSeleccion()"></td>
                            <td class="px-4 py-3.5"><div class="flex items-center gap-1.5"><a href="{{ route('hardware.show', $eq->Hw_Serial) }}" title="Ver detalle" class="grid size-8 place-items-center rounded-lg bg-brand-600 text-white shadow-sm transition hover:bg-brand-700"><i class="bi bi-eye-fill"></i></a><a href="{{ route('hardware.edit', $eq->Hw_Serial) }}" title="Editar" class="grid size-8 place-items-center rounded-lg bg-emerald-600 text-white shadow-md ring-1 ring-emerald-700/40 transition hover:bg-emerald-700"><i class="bi bi-pencil-fill"></i></a><a href="{{ route('mant.create', $eq->Hw_Serial) }}" title="Registrar mantenimiento" class="grid size-8 place-items-center rounded-lg bg-orange-600 text-white shadow-md ring-1 ring-orange-700/40 transition hover:bg-orange-700"><i class="bi bi-tools"></i></a></div></td>
                            <td class="px-4 py-3.5"><span class="font-mono text-xs font-bold text-slate-700">{{ $eq->Hw_Serial }}</span></td>
                            <td class="px-4 py-3.5"><p class="font-semibold text-slate-700">{{ $eq->Hw_Nombre }}</p>@if(!$eq->Activo)<span class="text-xs font-semibold text-red-600">Inactivo</span>@endif</td>
                            <td class="px-4 py-3.5 text-slate-600">{{ $eq->tipo->Nombre ?? '—' }}</td>
                            <td class="max-w-[180px] px-4 py-3.5 text-slate-600">{{ $eq->usuarioInv->UsuarioInvNombre ?? 'Sin asignar' }}</td>
                            <td class="px-4 py-3.5 text-slate-600">{{ $eq->usuarioInv->UsuarioInvCargo ?? '—' }}</td>
                            <td class="px-4 py-3.5 text-slate-600">{{ $eq->usuarioInv->UsuarioInvArea ?? '—' }}</td>
                            <td class="px-4 py-3.5 text-slate-600">{{ $eq->usuarioInv->UsuarioInvCorreo ?? '—' }}</td>
                            <td class="px-4 py-3.5 text-slate-600">{{ $eq->ubicacion->UbicacionNombre ?? '—' }}</td>
                            @if(auth()->user()->esAdmin())
                                <td class="px-4 py-3.5 text-sm text-slate-600">{{ $eq->Hw_FechaEntrega?->format('d/m/Y') ?? '—' }}</td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ auth()->user()->esAdmin() ? 11 : 10 }}"><x-empty-state icono="{{ $iconosModulo[$modulo] }}" texto="{{ $q !== '' ? 'Sin resultados para «' . $q . '».' : 'Aún no hay ' . strtolower($tituloModulo) . ' registrados.' }}" accion="{{ $rutasCrear[$modulo] }}" boton="{{ 'Registrar ' . ($modulo === 'computadores' ? 'computador' : ($modulo === 'impresoras' ? 'impresora' : 'cámara')) }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-3.5 text-sm text-slate-500">
            <div>{{ $hardware->links() }}</div>
            <div class="text-xs text-slate-400">
                @if(auth()->user()->esAdmin())
                    @if($borradoMasivoActivo)
                        Marque equipos de esta página para imprimir etiquetas QR o eliminarlos permanentemente.
                    @else
                        Marque equipos de esta página para imprimir etiquetas QR. Borrado masivo deshabilitado: falta la contraseña especial.
                    @endif
                    Fecha de entrega = día del préstamo al usuario.
                @else
                    Marque equipos de esta página para imprimir etiquetas QR.
                @endif
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    function tableSort(th) {
        const table = th.closest('table');
        const idx = Array.from(th.parentElement.children).indexOf(th);
        const asc = th.dataset.dir !== 'asc';
        table.querySelectorAll('th[data-sort]').forEach(h => delete h.dataset.dir);
        th.dataset.dir = asc ? 'asc' : 'desc';
        const tbody = table.querySelector('tbody');
        const filas = [...tbody.querySelectorAll('tr[data-row]')];
        filas.sort((a, b) => {
            const av = a.children[idx].innerText.trim().toLowerCase();
            const bv = b.children[idx].innerText.trim().toLowerCase();
            const an = parseFloat(av), bn = parseFloat(bv);
            const cmp = (!isNaN(an) && !isNaN(bn) && String(an) === av && String(bn) === bv) ? an - bn : av.localeCompare(bv, 'es');
            return cmp * (asc ? 1 : -1);
        });
        filas.forEach(tr => tbody.appendChild(tr));
        tbody.querySelectorAll('tr:not([data-row])').forEach(tr => tbody.appendChild(tr));
    }
</script>
@endpush

