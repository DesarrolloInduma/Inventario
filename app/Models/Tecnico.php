<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tecnico extends Model
{
    protected $table = 'Tecnico';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'activo' => 'boolean',
    ];

    public function mantenimientos()
    {
        return $this->hasMany(Mantenimiento::class, 'tecnico_id', 'id');
    }
}
