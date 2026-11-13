<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Estatus extends Model
{
    protected $table = 'estatus';
    protected $primaryKey = 'id_estatus';
    public $timestamps = false;

    protected $fillable = ['clave_estatus', 'descripcion'];
}