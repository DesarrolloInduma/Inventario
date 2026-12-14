@extends('layouts.app')

@section('title', 'Inicio')

@section('content')

<div class="relative mb-6 overflow-hidden rounded-3xl bg-[#14212b] px-6 py-7 text-white shadow-[0_18px_45px_-25px_rgb(15_23_42/.5)] sm:px-8">
    <div class="induma-grid pointer-events-none absolute inset-0 opacity-50"></div>
    <div class="relative flex flex-wrap items-end justify-between gap-5">
        <div>
            <p class="font-display text-xs font-bold uppercase tracking-[.28em] text-cyan-300">Centro de operaciones · INDUMA S.A.S.</p>
            <h2 class="mt-2 font-display text-4xl font-bold uppercase tracking-wide sm:text-5xl">Panel de control</h2>
            <p class="mt-2 max-w-xl text-sm text-slate-300">Inteligencia de inventario: estado, asignación, ubicación, mantenimiento y antigüedad.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('dashboard.export') }}" data-no-loader
               class="inline-flex items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-3 py-2 text-xs font-bold uppercase tracking-wide text-white transition hover:bg-white/15">
                <i class="bi bi-download"></i> Exportar CSV
            </a>
            <div class="flex items-center gap-2 rounded-xl border border-white/10 bg-white/[.06] px-3 py-2 text-xs font-semibold text-slate-200">
                <span class="size-2 rounded-full bg-emerald-400"></span> Sistema operativo
            </div>
        </div>
    </div>
</div>

{{-- KPIs principales --}}
<div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
    @php
        $kpis = [
            ['Activos totales', $metricas['total'], 'bi-pc-display', 'from-[#b3072d] to-[#7f0624]', 'hardware.index'],
            ['En operación', $metricas['activos'], 'bi-check2-circle', 'from-emerald-500 to-emerald-700', 'hardware.index'],
            ['Inactivos', $metricas['inactivos'], 'bi-x-octagon', 'from-slate-500 to-slate-700', 'hardware.index'],
            ['Asignados', $metricas['asignados'], 'bi-person-check', 'from-cyan-500 to-cyan-700', null],
            ['Disponibles', $metricas['disponibles'], 'bi-box-seam', 'from-sky-600 to-slate-700', null],
            ['Mant. pendientes', $metricas['mant_pendientes'], 'bi-tools', 'from-orange-500 to-orange-700', 'alertas.index'],
        ];
    @endphp
    @foreach($kpis as [$label, $valor, $icono, $gradiente, $ruta])
        @php($tag = $ruta ? 'a' : 'div')
        <{{ $tag }} @if($ruta) href="{{ route($ruta) }}" data-loading="{{ $label }}" @endif
             class="group block rounded-3xl border border-slate-200 bg-white p-5 shadow-card transition hover:-translate-y-0.5 hover:shadow-pop">
            <div class="mb-3 grid size-11 place-items-center rounded-2xl bg-gradient-to-br {{ $gradiente }} text-white shadow-md transition group-hover:scale-105">
                <i class="bi {{ $icono }} text-lg"></i>
            </div>
            <p class="text-2xl font-extrabold tracking-tight text-slate-800" data-count="{{ $valor }}">{{ number_format($valor) }}</p>
            <p class="mt-0.5 text-xs font-medium text-slate-400">{{ $label }}</p>
        </{{ $tag }}>
    @endforeach
</div>

{{-- Estado operativo --}}
<div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600 shadow-card">
        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Mantenimientos hechos</p>
        <p class="mt-1 text-xl font-extrabold text-slate-800">{{ number_format($metricas['mant_hechos']) }}</p>
    </div>
    <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600 shadow-card">
        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Equipos al día (mant.)</p>
        <p class="mt-1 text-xl font-extrabold text-emerald-700">{{ number_format($metricas['mant_al_dia']) }}</p>
    </div>
    <a href="{{ route('mant.calendario') }}" class="rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600 shadow-card">
        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Mantenimientos programados</p>
        <p class="mt-1 text-xl font-extrabold text-sky-700">{{ number_format($metricas['mant_programados'] ?? 0) }}</p>
    </a>
    <a href="{{ route('mant.index', ['estado' => 'vencido']) }}" class="rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600 shadow-card">
        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Mantenimientos vencidos</p>
        <p class="mt-1 text-xl font-extrabold text-red-700">{{ number_format($metricas['mant_vencidos'] ?? 0) }}</p>
    </a>
    <a href="{{ route('mant.calendario') }}" class="rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600 shadow-card">
        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Próximos 30 días</p>
        <p class="mt-1 text-xl font-extrabold text-amber-700">{{ number_format($metricas['mant_proximos_30'] ?? 0) }}</p>
    </a>
    <a href="{{ route('alertas.index') }}" class="flex items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 transition hover:border-amber-300 hover:bg-amber-100">
        <i class="bi bi-bell text-lg"></i>
        <span><strong>{{ $alertasResumen['total'] }}</strong> alerta(s) activas</span>
        <i class="bi bi-chevron-right ml-auto text-xs"></i>
    </a>
    @if($alertasResumen['criticas'] > 0)
        <a href="{{ route('alertas.index', ['tipo' => 'critica']) }}" class="flex items-center gap-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 transition hover:border-red-300 hover:bg-red-100">
            <i class="bi bi-exclamation-triangle text-lg"></i>
            <span><strong>{{ $alertasResumen['criticas'] }}</strong> crítica(s)</span>
            <i class="bi bi-chevron-right ml-auto text-xs"></i>
        </a>
    @else
        <a href="{{ route('reportes.hardware') }}" class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-medium text-slate-700 transition hover:border-slate-300 hover:bg-slate-100">
            <i class="bi bi-funnel text-lg"></i>
            Reportes y filtros
            <i class="bi bi-chevron-right ml-auto text-xs"></i>
        </a>
    @endif
</div>

{{-- Gráficos fila 1 --}}
<div class="mt-6 grid gap-5 lg:grid-cols-3">
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
        <h3 class="flex items-center gap-2 text-sm font-bold text-slate-700"><i class="bi bi-pie-chart text-[#b3072d]"></i> Activos vs inactivos</h3>
        <div class="relative mt-4 h-56" data-chart>
            <canvas id="chartEstado"></canvas>
        </div>
    </div>
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
        <h3 class="flex items-center gap-2 text-sm font-bold text-slate-700"><i class="bi bi-people text-cyan-600"></i> Asignados vs disponibles</h3>
        <div class="relative mt-4 h-56" data-chart>
            <canvas id="chartAsignacion"></canvas>
        </div>
    </div>
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
        <h3 class="flex items-center gap-2 text-sm font-bold text-slate-700"><i class="bi bi-tools text-orange-500"></i> Mantenimiento (estado)</h3>
        <div class="relative mt-4 h-56" data-chart>
            <canvas id="chartMantEstado"></canvas>
        </div>
    </div>
</div>

{{-- Gráficos fila 2 --}}
<div class="mt-5 grid gap-5 lg:grid-cols-3">
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
        <h3 class="flex items-center gap-2 text-sm font-bold text-slate-700"><i class="bi bi-geo-alt text-[#b3072d]"></i> Por ubicación / planta</h3>
        @if($chartUbicaciones['data']->sum() === 0)
            <x-empty-state small icono="bi-geo-alt" texto="Sin ubicaciones con equipos activos." />
        @else
            <div class="relative mt-4 h-56" data-chart>
                <canvas id="chartUbicaciones"></canvas>
            </div>
        @endif
    </div>
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
        <h3 class="flex items-center gap-2 text-sm font-bold text-slate-700"><i class="bi bi-hourglass-split text-slate-600"></i> Antigüedad del parque</h3>
        <p class="mt-1 text-xs text-slate-400">Según fecha de ingreso o entrega</p>
        <div class="relative mt-4 h-52" data-chart>
            <canvas id="chartAntiguedad"></canvas>
        </div>
    </div>
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
        <h3 class="flex items-center gap-2 text-sm font-bold text-slate-700"><i class="bi bi-graph-up-arrow text-cyan-600"></i> Mantenimientos (6 meses)</h3>
        <div class="relative mt-4 h-56" data-chart>
            <canvas id="chartMant"></canvas>
        </div>
    </div>
</div>

{{-- Gráficos fila 3: existentes --}}
<div class="mt-5 grid gap-5 lg:grid-cols-2">
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
        <h3 class="flex items-center gap-2 text-sm font-bold text-slate-700"><i class="bi bi-pie-chart text-[#b3072d]"></i> Equipos por tipo</h3>
        @if($chartTipos['data']->sum() === 0)
            <x-empty-state small icono="bi-pie-chart" texto="Aún no hay equipos registrados." />
        @else
            <div class="relative mt-4 h-56" data-chart>
                <canvas id="chartTipos"></canvas>
            </div>
        @endif
    </div>
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
        <h3 class="flex items-center gap-2 text-sm font-bold text-slate-700"><i class="bi bi-bar-chart text-[#b3072d]"></i> Top marcas</h3>
        @if($chartMarcas['data']->sum() === 0)
            <x-empty-state small icono="bi-bar-chart" texto="Aún no hay equipos registrados." />
        @else
            <div class="relative mt-4 h-56" data-chart>
                <canvas id="chartMarcas"></canvas>
            </div>
        @endif
    </div>
</div>

{{-- Licencias + recientes --}}
<div class="mt-6 grid gap-5 lg:grid-cols-3">
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
        <h3 class="flex items-center gap-2 text-sm font-bold text-slate-700"><i class="bi bi-key-fill text-[#b3072d]"></i> Licencias</h3>
        <p class="mt-4 flex items-baseline gap-2">
            <span class="text-4xl font-extrabold tracking-tight text-slate-800">{{ number_format($licenciasResumen['asignadas']) }}</span>
            <span class="text-sm text-slate-400">asignadas de {{ number_format(max($licenciasResumen['compradas'], $licenciasResumen['asignadas'])) }}</span>
        </p>
        @php($pct = $licenciasResumen['compradas'] > 0 ? min(100, round($licenciasResumen['asignadas'] / $licenciasResumen['compradas'] * 100)) : ($licenciasResumen['asignadas'] > 0 ? 100 : 0))
        <div class="mt-4 h-2.5 overflow-hidden rounded-full bg-slate-100">
            <div class="h-full rounded-full bg-gradient-to-r from-[#b3072d] to-cyan-600 transition-all duration-700" style="width: {{ $pct }}%"></div>
        </div>
        <p class="mt-2 text-xs text-slate-400">{{ $pct }}% de la capacidad comprada en uso</p>
        <dl class="mt-4 grid grid-cols-2 gap-2 text-xs">
            <div class="rounded-xl bg-amber-50 px-3 py-2">
                <dt class="font-medium text-amber-700">Por vencer</dt>
                <dd class="text-lg font-extrabold text-amber-900">{{ number_format($licenciasResumen['por_vencer'] ?? 0) }}</dd>
            </div>
            <div class="rounded-xl bg-red-50 px-3 py-2">
                <dt class="font-medium text-red-700">Vencidas</dt>
                <dd class="text-lg font-extrabold text-red-900">{{ number_format($licenciasResumen['vencidas'] ?? 0) }}</dd>
            </div>
            <div class="rounded-xl bg-violet-50 px-3 py-2">
                <dt class="font-medium text-violet-700">Excesos</dt>
                <dd class="text-lg font-extrabold text-violet-900">{{ number_format($licenciasResumen['excesos'] ?? 0) }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 px-3 py-2">
                <dt class="font-medium text-slate-600">Sin asignar</dt>
                <dd class="text-lg font-extrabold text-slate-800">{{ number_format($licenciasResumen['sin_asignar'] ?? 0) }}</dd>
            </div>
        </dl>
        <a href="{{ route('softlic.index') }}" class="mt-5 inline-flex items-center gap-1.5 text-sm font-semibold text-[#b3072d] transition hover:text-[#7f0624]">
            Gestionar licencias <i class="bi bi-arrow-right text-xs"></i>
        </a>
    </div>

    <div class="lg:col-span-2 rounded-3xl border border-slate-200 bg-white shadow-card">
        <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
            <h3 class="flex items-center gap-2 text-sm font-bold text-slate-700"><i class="bi bi-clock-history text-[#b3072d]"></i> Último hardware registrado</h3>
            <a href="{{ route('hardware.index') }}" class="text-xs font-semibold text-[#b3072d] hover:text-[#7f0624]">Ver todos →</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-slate-100 text-[11px] uppercase tracking-wider text-slate-400">
                        <th class="px-6 py-3 font-semibold">Serial</th>
                        <th class="px-6 py-3 font-semibold">Equipo</th>
                        <th class="px-6 py-3 font-semibold hidden sm:table-cell">Tipo</th>
                        <th class="px-6 py-3 font-semibold hidden md:table-cell">Asignado a</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recientes as $eq)
                        <tr class="border-b border-slate-50 transition last:border-0 hover:bg-slate-50/70">
                            <td class="px-6 py-3.5"><span class="rounded-lg bg-slate-100 px-2 py-1 font-mono text-xs font-semibold text-slate-600">{{ $eq->Hw_Serial }}</span></td>
                            <td class="px-6 py-3.5 font-medium text-slate-700">{{ $eq->Hw_Nombre }}</td>
                            <td class="hidden px-6 py-3.5 text-slate-500 sm:table-cell">{{ $eq->tipo->Nombre ?? '—' }}</td>
                            <td class="hidden px-6 py-3.5 text-slate-500 md:table-cell">{{ $eq->usuarioInv->UsuarioInvNombre ?? '—' }}</td>
                            <td class="px-6 py-3.5 text-right">
                                <a href="{{ route('hardware.show', $eq->Hw_Serial) }}" class="inline-grid size-8 place-items-center rounded-lg text-slate-400 transition hover:bg-red-50 hover:text-[#b3072d]"><i class="bi bi-chevron-right"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty-state icono="bi-pc-display" texto="Aún no hay hardware. Registra el primero con «Nuevo hardware»." accion="hardware.create" boton="Registrar hardware" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const induma = ['#b3072d', '#0891b2', '#f97316', '#10b981', '#475569', '#0f766e', '#e11d48', '#f59e0b'];

        makeChart(document.getElementById('chartEstado'), {
            type: 'doughnut',
            data: {
                labels: {!! json_encode($chartEstado['labels']->values()) !!},
                datasets: [{ data: {!! json_encode($chartEstado['data']->values()) !!}, backgroundColor: ['#10b981', '#64748b'], borderWidth: 2, borderColor: '#fff' }],
            },
            options: { maintainAspectRatio: false, cutout: '62%', plugins: { legend: { position: 'bottom' } } },
        });

        makeChart(document.getElementById('chartAsignacion'), {
            type: 'doughnut',
            data: {
                labels: {!! json_encode($chartAsignacion['labels']->values()) !!},
                datasets: [{ data: {!! json_encode($chartAsignacion['data']->values()) !!}, backgroundColor: ['#0891b2', '#94a3b8'], borderWidth: 2, borderColor: '#fff' }],
            },
            options: { maintainAspectRatio: false, cutout: '62%', plugins: { legend: { position: 'bottom' } } },
        });

        makeChart(document.getElementById('chartMantEstado'), {
            type: 'doughnut',
            data: {
                labels: {!! json_encode($chartMantEstado['labels']->values()) !!},
                datasets: [{ data: {!! json_encode($chartMantEstado['data']->values()) !!}, backgroundColor: ['#10b981', '#f97316'], borderWidth: 2, borderColor: '#fff' }],
            },
            options: { maintainAspectRatio: false, cutout: '62%', plugins: { legend: { position: 'bottom' } } },
        });

        @if($chartUbicaciones['data']->sum() > 0)
        makeChart(document.getElementById('chartUbicaciones'), {
            type: 'bar',
            data: {
                labels: {!! json_encode($chartUbicaciones['labels']->values()) !!},
                datasets: [{ data: {!! json_encode($chartUbicaciones['data']->values()) !!}, backgroundColor: '#b3072d', borderRadius: 8, maxBarThickness: 28 }],
            },
            options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { ticks: { precision: 0 }, grid: { color: 'rgba(148,163,184,.12)' } }, x: { grid: { display: false } } } },
        });
        @endif

        makeChart(document.getElementById('chartAntiguedad'), {
            type: 'bar',
            data: {
                labels: {!! json_encode($chartAntiguedad['labels']->values()) !!},
                datasets: [{ data: {!! json_encode($chartAntiguedad['data']->values()) !!}, backgroundColor: '#0891b2', borderRadius: 8, maxBarThickness: 28 }],
            },
            options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { ticks: { precision: 0 }, grid: { color: 'rgba(148,163,184,.12)' } }, x: { grid: { display: false } } } },
        });

        makeChart(document.getElementById('chartMant'), {
            type: 'line',
            data: {
                labels: {!! json_encode($chartMantenimientos['labels']) !!},
                datasets: [{
                    data: {!! json_encode($chartMantenimientos['data']) !!},
                    borderColor: '#0891b2',
                    backgroundColor: 'rgba(8,145,178,.08)',
                    fill: true, tension: .4,
                    pointBackgroundColor: '#0891b2', pointBorderColor: '#fff', pointBorderWidth: 2, pointRadius: 4,
                }],
            },
            options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: 'rgba(148,163,184,.12)' } }, x: { grid: { display: false } } } },
        });

        @if($chartTipos['data']->sum() > 0)
        makeChart(document.getElementById('chartTipos'), {
            type: 'doughnut',
            data: {
                labels: {!! json_encode($chartTipos['labels']->values()) !!},
                datasets: [{ data: {!! json_encode($chartTipos['data']->values()) !!}, backgroundColor: induma, borderWidth: 2, borderColor: '#fff' }],
            },
            options: { maintainAspectRatio: false, cutout: '62%', plugins: { legend: { position: 'right' } } },
        });

        makeChart(document.getElementById('chartMarcas'), {
            type: 'bar',
            data: {
                labels: {!! json_encode($chartMarcas['labels']->values()) !!},
                datasets: [{ data: {!! json_encode($chartMarcas['data']->values()) !!}, backgroundColor: '#b3072d', borderRadius: 8, maxBarThickness: 26 }],
            },
            options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { ticks: { precision: 0 }, grid: { color: 'rgba(148,163,184,.12)' } }, x: { grid: { display: false } } } },
        });
        @endif
    });
</script>
@endpush
