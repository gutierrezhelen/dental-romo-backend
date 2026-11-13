<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pago extends Model
{
    protected $table = 'pagos';
    protected $primaryKey = 'id_pago';
    public $timestamps = false;

    protected $fillable = [
        'id_paciente', 'id_tratamiento', 'id_cita', 'id_tipo_pago',
        'monto_abono', 'concepto', 'fecha_pago', 'referencia',
        'id_estatus', 'observaciones'
    ];
}