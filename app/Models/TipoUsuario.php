<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TipoUsuario extends Model
{
    protected $table = 'tipo_usuarios';
    protected $primaryKey = 'id_tipo_usuario';
    public $timestamps = false;

    protected $fillable = ['tipo_usuario', 'descripcion_pagina_principal', 'acceso_usuario'];
}