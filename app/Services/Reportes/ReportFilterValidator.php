<?php

namespace App\Services\Reportes;

use App\Models\Tipo;
use App\Models\Ubicacion;
use App\Models\UsuarioInv;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportFilterValidator
{
    /**
     * @param  list<string>  $allowedKeys
     * @return array<string, mixed>
     */
    public function validate(Request $request, array $allowedKeys): array
    {
        $rules = [];

        if (in_array('sede', $allowedKeys, true)) {
            $rules['sede'] = ['nullable', 'string', 'max:120', Rule::in(Ubicacion::SEDES)];
        }
        if (in_array('ubicacion', $allowedKeys, true)) {
            $rules['ubicacion'] = ['nullable', 'integer', 'exists:Ubicacion,UbicacionId'];
        }
        if (in_array('responsable', $allowedKeys, true)) {
            $rules['responsable'] = ['nullable', 'string', 'max:30', 'exists:UsuarioInv,UsuarioInvID'];
        }
        if (in_array('estado', $allowedKeys, true)) {
            $rules['estado'] = ['nullable', 'string', Rule::in([
                'activo', 'inactivo', 'todos',
                'vigente', 'por_vencer', 'vencida', 'perpetua',
                'programado', 'en_proceso', 'completado', 'cancelado', 'vencido',
                'garantia_vigente', 'garantia_por_vencer', 'garantia_vencida', 'sin_garantia',
            ])];
        }
        if (in_array('categoria', $allowedKeys, true)) {
            $rules['categoria'] = ['nullable', 'string', 'max:80'];
        }
        if (in_array('periodo', $allowedKeys, true)) {
            $rules['desde'] = ['nullable', 'date'];
            $rules['hasta'] = ['nullable', 'date'];
        }

        $data = $request->validate($rules);

        if (! empty($data['desde']) && ! empty($data['hasta']) && $data['hasta'] < $data['desde']) {
            throw ValidationException::withMessages([
                'hasta' => 'La fecha hasta debe ser posterior o igual a desde.',
            ]);
        }

        // Si hay sede y ubicación, la ubicación debe coincidir con la sede.
        if (! empty($data['sede']) && ! empty($data['ubicacion'])) {
            $nombre = Ubicacion::query()->whereKey($data['ubicacion'])->value('UbicacionNombre');
            if ($nombre && strcasecmp(trim((string) $nombre), trim((string) $data['sede'])) !== 0) {
                throw ValidationException::withMessages([
                    'ubicacion' => 'La ubicación no pertenece a la sede seleccionada.',
                ]);
            }
        }

        if (! empty($data['categoria']) && in_array('categoria', $allowedKeys, true)) {
            // Categoría de mantenimiento: preventivo|correctivo o tipo de movimiento.
            $ok = in_array($data['categoria'], [
                'preventivo', 'correctivo',
                'usuario', 'ubicacion', 'baja', 'reactivacion',
            ], true) || Tipo::query()->where('Nombre', $data['categoria'])->exists();
            if (! $ok) {
                throw ValidationException::withMessages([
                    'categoria' => 'Categoría no válida.',
                ]);
            }
        }

        // Descartar claves no permitidas aunque vengan en la request.
        $clean = [];
        foreach ($allowedKeys as $key) {
            if ($key === 'periodo') {
                if (array_key_exists('desde', $data)) {
                    $clean['desde'] = $data['desde'] ?? null;
                }
                if (array_key_exists('hasta', $data)) {
                    $clean['hasta'] = $data['hasta'] ?? null;
                }
                continue;
            }
            if (array_key_exists($key, $data) && $data[$key] !== null && $data[$key] !== '') {
                $clean[$key] = $data[$key];
            }
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, string>
     */
    public function etiquetas(array $filters): array
    {
        $out = [];
        if (! empty($filters['sede'])) {
            $out['Sede'] = (string) $filters['sede'];
        }
        if (! empty($filters['ubicacion'])) {
            $out['Ubicación'] = (string) (Ubicacion::query()->whereKey($filters['ubicacion'])->value('UbicacionNombre') ?? $filters['ubicacion']);
        }
        if (! empty($filters['responsable'])) {
            $out['Responsable'] = (string) (UsuarioInv::query()->whereKey($filters['responsable'])->value('UsuarioInvNombre') ?? $filters['responsable']);
        }
        if (! empty($filters['estado'])) {
            $out['Estado'] = (string) $filters['estado'];
        }
        if (! empty($filters['categoria'])) {
            $out['Categoría'] = (string) $filters['categoria'];
        }
        if (! empty($filters['desde'])) {
            $out['Desde'] = (string) $filters['desde'];
        }
        if (! empty($filters['hasta'])) {
            $out['Hasta'] = (string) $filters['hasta'];
        }

        return $out;
    }
}
