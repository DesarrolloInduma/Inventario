<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Software_Licenciado extends Model
{
    protected $table = 'Software_Licenciado';

    protected $primaryKey = 'Software_Id';

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = [
        'Software_Clave',
    ];

    public function tipoSoftware()
    {
        return $this->belongsTo(Tipo_Software::class, 'Soft_Tipo_Id', 'Soft_Tipo_Id');
    }

    public function hardwares()
    {
        return $this->belongsToMany(
            Hardware::class,
            'Hard_Soft',
            'Software_Id',
            'Hw_Serial'
        );
    }

    public function licencias(): HasMany
    {
        return $this->hasMany(SoftwareLicencia::class, 'software_id', 'Software_Id')
            ->orderByDesc('fecha_inicio')
            ->orderByDesc('id');
    }

    public function instalaciones(): HasMany
    {
        return $this->hasMany(SoftwareInstalacion::class, 'software_id', 'Software_Id')
            ->orderByDesc('id');
    }
}
