<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Consentimiento extends Model
{
    protected $table = 'consentimientos';

    protected $primaryKey = 'id_consentimiento';

    public $timestamps = false;

    protected $fillable = [
        'id_paciente',
        'id_tratamiento',
        'id_cita',
        'tipo_consentimiento',
        'contenido',
        'aceptado',
        'fecha_consentimiento',
        'firma',
        'observaciones'
    ];

    protected $casts = [
        'aceptado' => 'boolean',
        'fecha_consentimiento' => 'datetime'
    ];

    /*
    |--------------------------------------------------------------------------
    | Relación con paciente
    |--------------------------------------------------------------------------
    */

    public function paciente()
    {
        return $this->belongsTo(
            Paciente::class,
            'id_paciente',
            'id_paciente'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Relación con tratamiento
    |--------------------------------------------------------------------------
    */

    public function tratamiento()
    {
        return $this->belongsTo(
            Tratamiento::class,
            'id_tratamiento',
            'id_tratamiento'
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
}