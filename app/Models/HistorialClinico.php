<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HistorialClinico extends Model
{
    protected $table = 'historial_clinico';

    protected $primaryKey = 'id_historial';

    public $timestamps = false;

    protected $fillable = [
        'id_expediente',
        'id_cita',
        'id_usuario',
        'fecha_registro',
        'motivo_consulta',
        'antecedentes_medicos',
        'alergias',
        'medicamentos',
        'diagnostico',
        'observaciones',
        'notas_clinicas'
    ];

    /*
    |--------------------------------------------------------------------------
    | Relación con expediente
    |--------------------------------------------------------------------------
    */
    public function expediente()
    {
        return $this->belongsTo(
            Expediente::class,
            'id_expediente',
            'id_expediente'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Relación con cita
    |--------------------------------------------------------------------------
    */
    public function cita()
    {
        return $this->belongsTo(
            Cita::class,
            'id_cita',
            'id_cita'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Relación con usuario
    |--------------------------------------------------------------------------
    */
    public function usuario()
    {
        return $this->belongsTo(
            Usuario::class,
            'id_usuario',
            'id_usuario'
        );
    }
}
