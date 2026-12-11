<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Mantenimiento extends Model
{
    protected $table = 'Mantenimiento';

    protected $primaryKey = 'mantenimiento_Id';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'mantenimiento_fecha' => 'date',
        'fecha_programada' => 'date',
        'fecha_realizacion' => 'date',
        'diagnostico_reservado' => 'boolean',
        'mantenimiento_RFE_C' => 'boolean',
        'mantenimiento_ST_C' => 'boolean',
        'mantenimiento_STYM_C' => 'boolean',
        'mantenimiento_LP_C' => 'boolean',
        'mantenimiento_LTYM_C' => 'boolean',
        'mantenimiento_LM_C' => 'boolean',
        'mantenimiento_O_C' => 'boolean',
    ];

    public function hardware()
    {
        return $this->belongsTo(Hardware::class, 'Hw_Serial', 'Hw_Serial');
    }

    public function tecnico()
    {
        return $this->belongsTo(Tecnico::class, 'tecnico_id', 'id');
    }

    public function fotos()
    {
        return $this->hasMany(MantenimientoFoto::class, 'mantenimiento_Id', 'mantenimiento_Id')
            ->orderBy('id');
    }

    public function estadoVisible(?Carbon $hoy = null): string
    {
        $hoy = ($hoy ?? now())->copy()->startOfDay();
        $estado = $this->estado ?: 'completado';

        if ($estado === 'programado' && $this->fecha_programada && $this->fecha_programada->copy()->startOfDay()->lt($hoy)) {
            return 'vencido';
        }

        return $estado;
    }

    public function fechaCalendario(): ?Carbon
    {
        return $this->fecha_programada ?? $this->fecha_realizacion ?? $this->mantenimiento_fecha;
    }

    public function diagnosticoVisiblePara(?User $user): bool
    {
        if ($user?->esAdmin()) {
            return true;
        }

        return ! $this->diagnostico_reservado;
    }

    public function etiquetaEstado(): string
    {
        return match ($this->estadoVisible()) {
            'programado' => 'Programado',
            'en_proceso' => 'En proceso',
            'completado' => 'Completado',
            'cancelado' => 'Cancelado',
            'vencido' => 'Vencido',
            default => ucfirst((string) $this->estadoVisible()),
        };
    }
}
