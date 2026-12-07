<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tratamiento extends Model
{
    protected $table = 'tratamientos';

    protected $primaryKey = 'id_tratamiento';

    public $timestamps = false;

    protected $fillable = [
        'id_paciente',
        'id_dentista',
        'id_cita',
        'nombre_tratamiento',
        'descripcion',
        'diagnostico',
        'costo_total',
        'fecha_inicio',
        'fecha_fin',
        'id_estatus',
        'observaciones',
    ];

    public function paciente()
    {
        return $this->belongsTo(
            Paciente::class,
            'id_paciente',
            'id_paciente'
        );
    }

    public function mcd()
    {
        return $this->belongsTo(
            Mcd::class,
            'id_dentista',
            'id_dentista'
        );
    }

    public function estatus()
    {
        return $this->belongsTo(
            Estatus::class,
            'id_estatus',
            'id_estatus'
        );
    }

    public function cita()
    {
        return $this->belongsTo(
            Cita::class,
            'id_cita',
            'id_cita'
        );
    }
}