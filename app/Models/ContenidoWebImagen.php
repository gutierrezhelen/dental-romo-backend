<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ContenidoWebImagen extends Model
{
    protected $table = 'contenido_web_imagenes';

    protected $primaryKey = 'id_imagen';

    public $timestamps = true;

    protected $fillable = [
        'id_contenido',
        'ruta',
        'descripcion',
        'orden',
    ];

    protected $casts = [
        'id_contenido' => 'integer',
        'orden' => 'integer',
    ];

    protected $appends = ['url'];

    public function getUrlAttribute()
    {
        return $this->ruta
            ? Storage::disk('public')->url($this->ruta)
            : null;
    }

    public function contenido()
    {
        return $this->belongsTo(ContenidoWeb::class, 'id_contenido', 'id_contenido');
    }
}
