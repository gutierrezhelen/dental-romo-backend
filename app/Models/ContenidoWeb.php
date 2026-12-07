<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContenidoWeb extends Model
{
    protected $table = 'contenido_web';

    protected $primaryKey = 'id_contenido';

    public $timestamps = true;

    protected $fillable = [
        'clave',
        'titulo',
        'subtitulo',
        'titulo_secundario',
        'contenido',
        'imagen',
        'visible',
        'orden',
    ];

    protected $casts = [
        'visible' => 'boolean',
        'orden' => 'integer',
    ];

    /** Imágenes que pertenecen a esta sección del sitio público. */
    public function imagenes()
    {
        return $this->hasMany(ContenidoWebImagen::class, 'id_contenido', 'id_contenido')
            ->orderBy('orden')
            ->orderBy('id_imagen');
    }
}
