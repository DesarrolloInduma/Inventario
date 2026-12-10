<?php

namespace App\Services;

use App\Models\Cambio_de_Usuario;
use App\Models\Hardware;
use App\Models\Ubicacion;
use App\Models\User;
use App\Models\UsuarioInv;
use Illuminate\Support\Str;

class HardwareHistorial
{
    public const TIPO_USUARIO = 'usuario';
    public const TIPO_UBICACION = 'ubicacion';
    public const TIPO_BAJA = 'baja';
    public const TIPO_REACTIVACION = 'reactivacion';

    public function registrar(
        Hardware $hardware,
        string $tipo,
        ?string $anterior,
        ?string $nuevo,
        ?User $actor = null,
        ?string $motivo = null,
        ?\DateTimeInterface $fecha = null
    ): Cambio_de_Usuario {
        $who = $actor?->email ?? auth()->user()?->email ?? 'sistema';
        $nuevoLabel = Str::limit((string) ($nuevo ?? ''), 120, '');
        $anteriorLabel = Str::limit((string) ($anterior ?? ''), 120, '');

        return Cambio_de_Usuario::create([
            'Hard_Srl' => $hardware->Hw_Serial,
            'TipoMovimiento' => $tipo,
            'ValorAnterior' => $anteriorLabel !== '' ? $anteriorLabel : null,
            'ValorNuevo' => $nuevoLabel !== '' ? $nuevoLabel : null,
            'RegistradoPor' => Str::limit($who, 80, ''),
            'Motivo' => $motivo !== null && trim($motivo) !== '' ? Str::limit(trim($motivo), 300, '') : null,
            // Legacy columns: keep UsuarioActual populated for user moves / readable summary.
            'UsuarioActual' => Str::limit($tipo === self::TIPO_USUARIO
                ? ($nuevoLabel !== '' ? $nuevoLabel : 'Sin asignar')
                : ($tipo.' → '.($nuevoLabel !== '' ? $nuevoLabel : '—')), 30, ''),
            'FechaCambio' => ($fecha ?? now())->format('Y-m-d'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<string> Fields already recorded in historial (to skip in Auditoria noise)
     */
    public function registrarDesdeDiff(Hardware $hardware, array $before, array $after, ?User $actor = null, ?string $motivo = null): array
    {
        $recorded = [];

        $oldUser = $before['UsuarioInvID'] ?? null;
        $newUser = $after['UsuarioInvID'] ?? null;
        if ((string) $oldUser !== (string) $newUser) {
            $this->registrar(
                $hardware,
                self::TIPO_USUARIO,
                $this->labelUsuario($oldUser),
                $this->labelUsuario($newUser),
                $actor,
                $motivo
            );
            $recorded[] = 'UsuarioInvID';
        }

        $oldUbi = $before['UbicacionId'] ?? null;
        $newUbi = $after['UbicacionId'] ?? null;
        if ((string) $oldUbi !== (string) $newUbi) {
            $this->registrar(
                $hardware,
                self::TIPO_UBICACION,
                $this->labelUbicacion($oldUbi),
                $this->labelUbicacion($newUbi),
                $actor,
                $motivo
            );
            $recorded[] = 'UbicacionId';
        }

        return $recorded;
    }

    private function labelUsuario(mixed $id): string
    {
        if ($id === null || $id === '') {
            return 'Sin asignar';
        }
        $u = UsuarioInv::find($id);

        return $u ? trim(($u->UsuarioInvNombre ?: (string) $id).(($u->UsuarioInvArea) ? ' · '.$u->UsuarioInvArea : '')) : (string) $id;
    }

    private function labelUbicacion(mixed $id): string
    {
        if ($id === null || $id === '') {
            return 'Sin ubicación';
        }
        $u = Ubicacion::find($id);

        return $u?->UbicacionNombre ?: (string) $id;
    }
}