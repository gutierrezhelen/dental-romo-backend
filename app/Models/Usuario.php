<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Usuario extends Model
{
    protected $table = 'usuarios';
    protected $primaryKey = 'id_usuario';
    public $timestamps = false;

    protected $fillable = [
        'nombre', 'apellidos', 'telefono', 'correo', 
        'fecha_registro', 'id_rol', 'id_acceso', 'id_estatus'
    ];

    public function rol()
    {
        return $this->belongsTo(Rol::class, 'id_rol', 'id_rol');
    }

    public function acceso()
    {
        return $this->belongsTo(Acceso::class, 'id_acceso', 'id_acceso');
    }

    public function estatus()
    {
        return $this->belongsTo(Estatus::class, 'id_estatus', 'id_estatus');
    }
}