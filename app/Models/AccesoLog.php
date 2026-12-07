<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccesoLog extends Model
{
    protected $table = 'acceso_log';
    protected $primaryKey = 'id_log';
    public $timestamps = false;

    protected $fillable = ['id_acceso', 'fecha', 'direccion_ip', 'exitoso'];
}