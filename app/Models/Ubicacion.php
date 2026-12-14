<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Ubicacion extends Model
{
    protected $table = 'Ubicacion';
    protected $primaryKey = 'UbicacionId';
    public $timestamps = false;

    protected $guarded = [];

    public const SEDES = [
        'Sede Tesorito',
        'Mi Casa Induma',
        'PYP',
    ];

    public static function paraSeleccion()
    {
        $orden = array_flip(self::SEDES);

        return static::query()
            ->get()
            ->filter(fn (self $ubicacion) => in_array(trim((string) $ubicacion->UbicacionNombre), self::SEDES, true))
            ->sortBy(fn (self $ubicacion) => $orden[trim((string) $ubicacion->UbicacionNombre)] ?? 99)
            ->values();
    }

    public static function idDesdeArea(?string $area): ?int
    {
        $nombre = self::nombreCanonico($area);
        $existente = static::query()
            ->get()
            ->first(fn (self $ubicacion) => strcasecmp(trim((string) $ubicacion->UbicacionNombre), $nombre) === 0);

        if ($existente) {
            return (int) $existente->UbicacionId;
        }

        return (int) static::query()->create(['UbicacionNombre' => $nombre])->UbicacionId;
    }

    public static function nombreCanonico(?string $area): string
    {
        $key = Str::lower(trim((string) $area));
        $key = preg_replace('/^\(caja\d+\)\s*/i', '', $key) ?? $key;
        $key = trim(preg_replace('/\s+/', ' ', $key) ?? $key);

        if ($key !== '' && str_contains($key, 'mi casa')) {
            return 'Mi Casa Induma';
        }

        if ($key !== '' && preg_match('/\bpyp\b/', $key)) {
            return 'PYP';
        }

        return 'Sede Tesorito';
    }
}
