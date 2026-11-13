<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expediente extends Model
{
    protected $table = 'expedientes';
    protected $primaryKey = 'id_expediente';
    public $timestamps = false;

    protected $fillable = ['id_paciente', 'fecha_apertura', 'observaciones_generales', 'id_estatus'];

    public function paciente()
    {
        return $this->belongsTo(Paciente::class, 'id_paciente', 'id_paciente');
    }

    public function historiales()
    {
        return $this->hasMany(HistorialClinico::class, 'id_expediente', 'id_expediente');
    }

    public function estatus()
    {
        return $this->belongsTo(Estatus::class, 'id_estatus', 'id_estatus');
    }
}