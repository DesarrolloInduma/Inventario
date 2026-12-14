<?php

namespace App\Http\Controllers;

use App\Models\AlertaNotificacion;
use App\Services\AlertasInventario;
use App\Services\AlertasSchedulerEstado;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AlertasController extends Controller
{
    public function index(AlertasInventario $alertas, AlertasSchedulerEstado $scheduler): View
    {
        $resumen = $alertas->resumen();
        $filtro = request('tipo');

        $items = $resumen['items'];
        if (is_string($filtro) && $filtro !== '') {
            $items = $items->filter(function (array $item) use ($filtro) {
                return match ($filtro) {
                    'mantenimiento' => str_starts_with((string) $item['tipo'], 'mantenimiento_'),
                    'leasing' => in_array($item['tipo'], ['leasing_vencido', 'leasing_proximo', 'renovacion_vencida', 'renovacion_proxima'], true),
                    'garantia' => in_array($item['tipo'], ['garantia_vencida', 'garantia_proxima'], true),
                    'licencia' => str_starts_with((string) $item['tipo'], 'licencia_'),
                    'sin_responsable' => $item['tipo'] === 'sin_responsable',
                    'sin_ubicacion' => $item['tipo'] === 'sin_ubicacion',
                    'asignacion' => in_array($item['tipo'], ['sin_responsable', 'sin_ubicacion'], true),
                    'critica' => $item['severidad'] === 'critica',
                    default => true,
                };
            })->values();
        }

        $schedulerEstado = null;
        if (auth()->user()?->esAdmin()) {
            $schedulerEstado = $scheduler->resumenAdmin(
                (int) config('alerts.scheduler_stale_hours', 25)
            );
        }

        return view('alertas.index', [
            'resumen' => $resumen,
            'items' => $items,
            'filtro' => $filtro,
            'recipients' => $alertas->recipients(),
            'schedulerEstado' => $schedulerEstado,
        ]);
    }

    public function historial(Request $request): View
    {
        abort_unless($request->user()?->esAdmin(), 403);

        $query = AlertaNotificacion::query()->orderByDesc('id');

        if ($tipo = $request->string('tipo')->trim()->toString()) {
            $query->where('tipo', $tipo);
        }
        if ($estado = $request->string('estado')->trim()->toString()) {
            $query->where('estado', $estado);
        }
        if ($dest = $request->string('destinatario')->trim()->toString()) {
            $query->where('destinatario', 'like', '%'.$dest.'%');
        }
        if ($serial = $request->string('activo')->trim()->toString()) {
            $query->where('activo_serial', 'like', '%'.$serial.'%');
        }

        $historial = $query->paginate(25)->withQueryString();

        return view('alertas.historial', [
            'historial' => $historial,
            'filtros' => [
                'tipo' => $tipo ?? '',
                'estado' => $estado ?? '',
                'destinatario' => $dest ?? '',
                'activo' => $serial ?? '',
            ],
        ]);
    }

    public function notificar(Request $request, AlertasInventario $alertas): RedirectResponse
    {
        abort_unless($request->user()?->esAdmin(), 403);

        $resultado = $alertas->notificarAdmins(force: $request->boolean('force'));

        if ($resultado['skipped'] && $resultado['sent'] === 0 && $resultado['failed'] === 0) {
            return back()->with('error', $resultado['skipped']);
        }

        if ($resultado['failed'] > 0 && $resultado['sent'] === 0) {
            return back()->with('error', 'Falló el envío a todos los destinatarios. Revise el historial de notificaciones.');
        }

        $msg = sprintf(
            'Notificación: %d enviado(s), %d fallido(s), %d omitido(s) → %s',
            $resultado['sent'],
            $resultado['failed'],
            $resultado['omitted'],
            implode(', ', $resultado['recipients']) ?: '(sin destinatarios)'
        );

        return back()->with('ok', $msg);
    }
}
