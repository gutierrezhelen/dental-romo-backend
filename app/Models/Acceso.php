<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Acceso extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $table = 'acceso';
    protected $primaryKey = 'id_acceso';
    public $timestamps = false;

    protected $fillable = [
        'nombre_usuario',
        'contrasena',
        'id_tipo_usuario',
        'id_estatus',
    ];

    protected $hidden = [
        'contrasena',
    ];

    // Indicar a Laravel que la columna de la contraseña es 'contrasena'
    public function getAuthPassword()
    {
        return $this->contrasena;
    }

    public function usuario()
    {
        return $this->hasOne(Usuario::class, 'id_acceso', 'id_acceso');
    }

    public function tipoUsuario()
    {
        return $this->belongsTo(TipoUsuario::class, 'id_tipo_usuario', 'id_tipo_usuario');
    }

    public function estatus()
    {
        return $this->belongsTo(Estatus::class, 'id_estatus', 'id_estatus');
    }
}