<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertaNotificacion extends Model
{
    protected $table = 'alerta_notificaciones';

    public const ESTADO_ENVIADO = 'enviado';

    public const ESTADO_FALLIDO = 'fallido';

    public const ESTADO_OMITIDO = 'omitido';

    protected $fillable = [
        'dedupe_key',
        'tipo',
        'activo_serial',
        'umbral',
        'destinatario',
        'canal',
        'estado',
        'error',
        'intentos',
        'meta',
        'notificado_at',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'notificado_at' => 'datetime',
            'intentos' => 'integer',
        ];
    }
}
