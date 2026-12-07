<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Mcd extends Model
{
    protected $table = 'dentistas'; // <--- Cambiado de 'mcd' a 'dentistas'
    protected $primaryKey = 'id_dentista'; // <--- Llave primaria en la tabla dentistas
    public $timestamps = false;

    protected $fillable = [
        'id_usuario',
        'cedula_profesional',
        'especialidad',
        'horario_atencion',
        'id_estatus'
    ];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    public function estatus()
    {
        return $this->belongsTo(Estatus::class, 'id_estatus', 'id_estatus');
    }
}