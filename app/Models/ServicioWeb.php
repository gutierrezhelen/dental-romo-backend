<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServicioWeb extends Model
{
    protected $table = 'servicios_web';
    protected $primaryKey = 'id_servicio_web';

    protected $fillable = [
        'categoria',
        'nombre',
        'descripcion',
        'orden',
        'visible',
    ];

    protected $casts = [
        'orden' => 'integer',
        'visible' => 'boolean',
    ];
}
