<?php

namespace App\Models;

use App\Services\SoftwareLicenciaEstado;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SoftwareLicencia extends Model
{
    protected $table = 'software_licencias';

    protected $guarded = [];

    protected $hidden = [
        'clave',
    ];

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date',
            'fecha_vencimiento' => 'date',
            'puestos_autorizados' => 'integer',
            'documento_tamanio' => 'integer',
            'clave' => 'encrypted',
        ];
    }

    public function software(): BelongsTo
    {
        return $this->belongsTo(Software_Licenciado::class, 'software_id', 'Software_Id');
    }

    public function instalaciones(): HasMany
    {
        return $this->hasMany(SoftwareInstalacion::class, 'licencia_id', 'id');
    }

    public function estado(?Carbon $hoy = null): string
    {
        return app(SoftwareLicenciaEstado::class)->estado($this, $hoy);
    }

    public function enExceso(): bool
    {
        if ($this->puestos_autorizados === null) {
            return false;
        }

        $usados = $this->relationLoaded('instalaciones')
            ? $this->instalaciones->count()
            : $this->instalaciones()->count();

        return $usados > (int) $this->puestos_autorizados;
    }

    public function sinInstalaciones(): bool
    {
        $usados = $this->relationLoaded('instalaciones')
            ? $this->instalaciones->count()
            : $this->instalaciones()->count();

        return $usados === 0;
    }
}
