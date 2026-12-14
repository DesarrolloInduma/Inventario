<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\Hardware;
use App\Models\User;
use Illuminate\Support\Str;

class HardwareBitacora
{
    /** @var list<string> */
    private const CRITICAL = [
        'Hw_Nombre',
        'UsuarioInvID',
        'PropietarioID',
        'ProveedorID',
        'LeasingID',
        'UbicacionId',
        'TipoID',
        'ModeloID',
        'Hw_FechaEntrega',
        'Hw_FechaIngresoInventario',
        'Hw_Estado',
        'Activo',
        'Revisado',
    ];

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  list<string>  $skipFields
     */
    public function registrarCambio(
        Hardware $hardware,
        array $before,
        array $after,
        ?User $actor = null,
        string $accion = 'actualización',
        array $skipFields = []
    ): ?Auditoria {
        $parts = [];
        foreach (self::CRITICAL as $field) {
            if (in_array($field, $skipFields, true)) {
                continue;
            }
            $old = $this->stringify($before[$field] ?? null);
            $new = $this->stringify($after[$field] ?? null);
            if ($old === $new) {
                continue;
            }
            $parts[] = "{$field}: {$old}→{$new}";
        }

        if ($parts === [] && $accion === 'actualización') {
            return null;
        }

        $who = $actor?->email ?? auth()->user()?->email ?? 'sistema';
        $detalle = $parts === []
            ? "{$accion} por {$who}"
            : "{$accion} por {$who}: ".implode('; ', $parts);

        $hardware->loadMissing(['tipo', 'monitor', 'usuarioInv']);

        return Auditoria::create([
            'FechaAuditoria' => now(),
            'Observaciones' => Str::limit('[BITÁCORA] '.$detalle, 300, ''),
            'UsuarioInvArea' => Str::limit((string) ($hardware->usuarioInv->UsuarioInvArea ?? 'Sin área'), 50, ''),
            'Hw_Nombre' => Str::limit((string) $hardware->Hw_Nombre, 50, ''),
            'UsuarioInvNombre' => Str::limit((string) ($hardware->usuarioInv->UsuarioInvNombre ?? 'Sin asignar'), 50, ''),
            'Hw_Serial' => $hardware->Hw_Serial,
            'TipoHardware' => Str::limit((string) ($hardware->tipo->Nombre ?? 'Sin tipo'), 50, ''),
            'MonitorID' => Str::limit((string) ($hardware->MonitorID ?? 'Sin monitor'), 50, ''),
            'Monitor_Modelo' => Str::limit((string) ($hardware->monitor->Monitor_Modelo ?? 'Sin modelo'), 20, ''),
            'SistemaOperativo' => 'Bitácora',
            'ClaveSO' => '—',
            'Office' => 'Bitácora',
            'ClaveOffice' => '—',
        ]);
    }

    public function registrarEvento(Hardware $hardware, string $detalle, ?User $actor = null): Auditoria
    {
        $who = $actor?->email ?? auth()->user()?->email ?? 'sistema';
        $hardware->loadMissing(['tipo', 'monitor', 'usuarioInv']);

        $serial = $hardware->Hw_Serial;
        $serialValido = $serial && Hardware::query()->whereKey($serial)->exists();

        return Auditoria::create([
            'FechaAuditoria' => now(),
            'Observaciones' => Str::limit('[BITÁCORA] '.$detalle.' por '.$who, 300, ''),
            'UsuarioInvArea' => Str::limit((string) ($hardware->usuarioInv->UsuarioInvArea ?? 'Sin área'), 50, ''),
            'Hw_Nombre' => Str::limit((string) $hardware->Hw_Nombre, 50, ''),
            'UsuarioInvNombre' => Str::limit((string) ($hardware->usuarioInv->UsuarioInvNombre ?? 'Sin asignar'), 50, ''),
            'Hw_Serial' => $serialValido ? $serial : null,
            'TipoHardware' => Str::limit((string) ($hardware->tipo->Nombre ?? 'Software'), 50, ''),
            'MonitorID' => Str::limit((string) ($hardware->MonitorID ?? 'Sin monitor'), 50, ''),
            'Monitor_Modelo' => Str::limit((string) ($hardware->monitor->Monitor_Modelo ?? 'Sin modelo'), 20, ''),
            'SistemaOperativo' => 'Bitácora',
            'ClaveSO' => '—',
            'Office' => 'Bitácora',
            'ClaveOffice' => '—',
        ]);
    }

    private function stringify(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '∅';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return trim((string) $value);
    }
}