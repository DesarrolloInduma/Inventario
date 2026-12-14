<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SoftwareInstalacion extends Model
{
    protected $table = 'software_instalaciones';

    protected $guarded = [];

    public function software(): BelongsTo
    {
        return $this->belongsTo(Software_Licenciado::class, 'software_id', 'Software_Id');
    }

    public function licencia(): BelongsTo
    {
        return $this->belongsTo(SoftwareLicencia::class, 'licencia_id', 'id');
    }

    public function hardware(): BelongsTo
    {
        return $this->belongsTo(Hardware::class, 'Hw_Serial', 'Hw_Serial');
    }

    public function usuarioInv(): BelongsTo
    {
        return $this->belongsTo(UsuarioInv::class, 'UsuarioInvID', 'UsuarioInvID');
    }
}
