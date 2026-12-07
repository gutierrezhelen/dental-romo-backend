<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notificacion extends Model
{
    protected $table = 'notificaciones';
    protected $primaryKey = 'id_notificacion';
    public $timestamps = false;

    protected $fillable = [
        'id_tipo_notificacion', 'id_paciente', 'id_cita', 'id_pago',
        'titulo', 'mensaje', 'fecha_programada', 'fecha_envio',
        'leida', 'id_estatus'
    ];
}