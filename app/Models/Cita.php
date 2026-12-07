<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Cita extends Model
{
    use HasFactory;

    protected $table = 'citas';

    protected $primaryKey = 'id_cita';

    public $timestamps = false;

    protected $fillable = [
        'id_paciente',
        'id_dentista',
        'fecha',
        'hora',
        'duracion_minutos',
        'motivo',
        'id_estatus',
        'observaciones',
        'fecha_registro',
    ];

    /**
     * Paciente relacionado con la cita.
     */
    public function paciente()
    {
        return $this->belongsTo(
            Paciente::class,
            'id_paciente',
            'id_paciente'
        );
    }

    /**
     * Dentista relacionado con la cita.
     */
    public function dentista()
    {
        return $this->belongsTo(
            Mcd::class,
            'id_dentista',
            'id_dentista'
        );
    }

    /**
     * Estado de la cita.
     */
    public function estatus()
    {
        return $this->belongsTo(
            Estatus::class,
            'id_estatus',
            'id_estatus'
        );
    }
}
