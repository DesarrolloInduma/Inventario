@extends('layouts.app')

@section('title', 'Alertas')
@section('page_title', 'Centro de alertas')

@section('content')
<div class="relative mb-6 overflow-hidden rounded-3xl bg-[#14212b] px-6 py-7 text-white shadow-[0_18px_45px_-25px_rgb(15_23_42/.5)] sm:px-8">
    <div class="induma-grid pointer-events-none absolute inset-0 opacity-50"></div>
    <div class="relative flex flex-wrap items-end justify-between gap-5">
        <div>
            <p class="font-display text-xs font-bold uppercase tracking-[.28em] text-cyan-300">Operación · INDUMA</p>
            <h2 class="mt-2 font-display text-3xl font-bold uppercase tracking-wide sm:text-4xl">Centro de alertas</h2>
            <p class="mt-2 max-w-2xl text-sm text-slate-300">
                Mantenimiento, leasing/renovación, garantías y equipos sin responsable o sin ubicación.
                Umbrales: aviso {{ $resumen['umbrales']['warn_days'] }} días · crítico {{ $resumen['umbrales']['critical_days'] }} días · ciclo mant. {{ $resumen['umbrales']['mantenimiento_ciclo_dias'] }} días.
            </p>
        </div>
        @if(auth()->user()->esAdmin())
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('alertas.historial') }}"
                   class="inline-flex items-center gap-2 rounded-xl border border-white/15 bg-white/5 px-4 py-2.5 text-xs font-bold uppercase tracking-wide text-white transition hover:bg-white/10">
                    <i class="bi bi-clock-history"></i> Historial
                </a>
                <form method="POST" action="{{ route('alertas.notificar') }}">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-4 py-2.5 text-xs font-bold uppercase tracking-wide text-white transition hover:bg-white/15 disabled:cursor-not-allowed disabled:opacity-40"
                            @disabled(! $resumen['mail_enabled'])>
                        <i class="bi bi-envelope"></i>
                        Notificar
                    </button>
                </form>
            </div>
        @endif
    </div>
</div>

@unless($resumen['mail_enabled'])
    <div class="mb-5 flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <i class="bi bi-info-circle mt-0.5"></i>
        <p>Correo no configurado para entrega real (mailer <code>log</code>/array). Las alertas siguen disponibles in-app. Configure SMTP (ver <code>docs/alertas-correo.md</code>) y/o <code>ALERT_EMAIL_ENABLED=true</code>. Destinatarios: {{ implode(', ', $recipients) ?: 'ALERT_EMAIL_RECIPIENTS' }} (@induma.com.co).</p>
    </div>
@endunless

@if(auth()->user()->esAdmin() && isset($schedulerEstado) && $schedulerEstado['retrasado'])
    <div class="mb-5 flex items-start gap-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
        <i class="bi bi-exclamation-octagon mt-0.5"></i>
        <div>
            <p class="font-bold">El programador de alertas no ha corrido a tiempo</p>
            <p class="mt-1">
                @if($schedulerEstado['ultima'])
                    Última ejecución exitosa de <code>alertas:notificar</code>:
                    {{ $schedulerEstado['ultima']->timezone(config('app.timezone', 'UTC'))->format('d/m/Y H:i') }}
                    (hace {{ number_format((float) ($schedulerEstado['horas_sin_ejecucion'] ?? 0), 1) }} h).
                @else
                    Aún no hay registro de una ejecución exitosa de <code>alertas:notificar</code>.
                @endif
                El aviso aparece cuando pasan más de {{ $schedulerEstado['limite_horas'] }} horas.
                En el servidor Docker verifique el contenedor <code>inventario-scheduler</code> (`docker compose ps`) según <code>docs/despliegue-docker.md</code>.
            </p>
        </div>
    </div>
@elseif(auth()->user()->esAdmin() && isset($schedulerEstado) && $schedulerEstado['ultima'])
    <div class="mb-5 flex items-start gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
        <i class="bi bi-check-circle mt-0.5"></i>
        <p>
            Última ejecución exitosa de <code>alertas:notificar</code>:
            {{ $schedulerEstado['ultima']->timezone(config('app.timezone', 'UTC'))->format('d/m/Y H:i') }}.
        </p>
    </div>
@endif

<div class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-7">
    @php
        $cards = [
            ['Todas', $resumen['total'], null, 'bi-bell', 'bg-slate-50 text-slate-600'],
            ['Críticas', $resumen['criticas'], 'critica', 'bi-exclamation-triangle', 'bg-red-50 text-red-600'],
            ['Mantenimiento', $resumen['por_tipo']['mantenimiento'], 'mantenimiento', 'bi-tools', 'bg-orange-50 text-orange-600'],
            ['Leasing / renov.', $resumen['por_tipo']['leasing'], 'leasing', 'bi-file-earmark-text', 'bg-cyan-50 text-cyan-700'],
            ['Garantías', $resumen['por_tipo']['garantia'], 'garantia', 'bi-shield-check', 'bg-emerald-50 text-emerald-700'],
            ['Licencias', $resumen['por_tipo']['licencia'] ?? 0, 'licencia', 'bi-key', 'bg-violet-50 text-violet-700'],
            ['Sin resp. / ubic.', $resumen['por_tipo']['sin_responsable'] + $resumen['por_tipo']['sin_ubicacion'], 'asignacion', 'bi-geo-alt', 'bg-amber-50 text-amber-700'],
        ];
    @endphp
    @foreach($cards as [$label, $valor, $tipoFiltro, $icono, $iconClass])
        <a href="{{ route('alertas.index', array_filter(['tipo' => $tipoFiltro])) }}"
           class="rounded-2xl border border-slate-200 bg-white px-4 py-4 shadow-card transition hover:border-brand-200 hover:shadow-pop {{ ($filtro ?: null) === $tipoFiltro ? 'ring-2 ring-brand-500/30' : '' }}">
            <div class="flex items-center gap-3">
                <span class="grid size-10 place-items-center rounded-xl {{ $iconClass }}"><i class="bi {{ $icono }}"></i></span>
                <div>
                    <p class="text-2xl font-extrabold text-slate-800">{{ $valor }}</p>
                    <p class="text-xs font-medium text-slate-400">{{ $label }}</p>
                </div>
            </div>
        </a>
    @endforeach
</div>

<div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-card">
    <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
        <h3 class="text-sm font-bold text-slate-700">{{ $items->count() }} alerta(s)</h3>
        @if($filtro)
            <a href="{{ route('alertas.index') }}" class="text-xs font-semibold text-brand-600 hover:underline">Quitar filtro</a>
        @endif
    </div>
    <ul class="divide-y divide-slate-100">
        @forelse($items as $item)
            <li class="flex flex-wrap items-start gap-3 px-6 py-4">
                <span class="mt-0.5 inline-flex rounded-md px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide
                    {{ $item['severidad'] === 'critica' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-800' }}">
                    {{ $item['severidad'] === 'critica' ? 'Crítica' : 'Aviso' }}
                </span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-slate-800">{{ $item['titulo'] }}</p>
                    <p class="mt-0.5 text-sm text-slate-500">{{ $item['detalle'] }}</p>
                    <p class="mt-1 font-mono text-xs text-slate-400">{{ $item['serial'] }} @if($item['nombre']) · {{ $item['nombre'] }} @endif</p>
                </div>
                <a href="{{ $item['url'] }}" class="inline-flex items-center gap-1 rounded-xl border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:border-brand-200 hover:bg-brand-50 hover:text-brand-700">
                    Ver equipo <i class="bi bi-chevron-right"></i>
                </a>
            </li>
        @empty
            <li class="px-6 py-10 text-center text-sm text-slate-400">Sin alertas con los criterios actuales.</li>
        @endforelse
    </ul>
</div>
@endsection
