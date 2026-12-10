<?php

namespace App\Http\Controllers;

use App\Services\AlertasInventario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AlertasController extends Controller
{
    public function index(AlertasInventario $alertas): View
    {
        $resumen = $alertas->resumen();
        $filtro = request('tipo');

        $items = $resumen['items'];
        if (is_string($filtro) && $filtro !== '') {
            $items = $items->filter(function (array $item) use ($filtro) {
                return match ($filtro) {
                    'mantenimiento' => in_array($item['tipo'], ['mantenimiento_vencido', 'mantenimiento_proximo'], true),
                    'leasing' => in_array($item['tipo'], ['leasing_vencido', 'leasing_proximo', 'renovacion_vencida', 'renovacion_proxima'], true),
                    'sin_responsable' => $item['tipo'] === 'sin_responsable',
                    'sin_ubicacion' => $item['tipo'] === 'sin_ubicacion',
                    'asignacion' => in_array($item['tipo'], ['sin_responsable', 'sin_ubicacion'], true),
                    'critica' => $item['severidad'] === 'critica',
                    default => true,
                };
            })->values();
        }

        return view('alertas.index', [
            'resumen' => $resumen,
            'items' => $items,
            'filtro' => $filtro,
        ]);
    }

    public function notificar(Request $request, AlertasInventario $alertas): RedirectResponse
    {
        abort_unless($request->user()?->esAdmin(), 403);

        $resultado = $alertas->notificarAdmins();

        if ($resultado['skipped']) {
            return back()->with('error', $resultado['skipped']);
        }

        return back()->with(
            'ok',
            'Resumen enviado a '.count($resultado['recipients']).' administrador(es) @induma.com.'
        );
    }
}
