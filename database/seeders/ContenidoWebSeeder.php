<?php

namespace Database\Seeders;

use App\Models\ContenidoWeb;
use Illuminate\Database\Seeder;

class ContenidoWebSeeder extends Seeder
{
    public function run(): void
    {
        $contenidos = [
            [
                'clave' => 'hero',
                'titulo' => 'Tu salud dental, nuestra prioridad',
                'subtitulo' => 'Cuidamos tu sonrisa con profesionalismo y calidez.',
                'contenido' => null,
                'imagen' => null,
                'visible' => true,
                'orden' => 1,
            ],
            [
                'clave' => 'nosotros',
                'titulo' => 'Conoce Dental Romo',
                'subtitulo' => null,
                'contenido' => null,
                'imagen' => null,
                'visible' => true,
                'orden' => 2,
            ],
            [
                'clave' => 'servicios',
                'titulo' => 'Nuestros servicios',
                'subtitulo' => 'Atención dental para cuidar tu sonrisa.',
                'contenido' => null,
                'imagen' => null,
                'visible' => true,
                'orden' => 3,
            ],
            [
                'clave' => 'mision',
                'titulo' => 'Nuestra misión',
                'subtitulo' => null,
                'contenido' => null,
                'imagen' => null,
                'visible' => true,
                'orden' => 4,
            ],
            [
                'clave' => 'vision',
                'titulo' => 'Nuestra visión',
                'subtitulo' => null,
                'contenido' => null,
                'imagen' => null,
                'visible' => true,
                'orden' => 5,
            ],
            [
                'clave' => 'valores',
                'titulo' => 'Nuestros valores',
                'subtitulo' => null,
                'contenido' => null,
                'imagen' => null,
                'visible' => true,
                'orden' => 6,
            ],
            [
                'clave' => 'consejos',
                'titulo' => 'Consejos dentales',
                'subtitulo' => 'Cuida tu sonrisa todos los días.',
                'contenido' => null,
                'imagen' => null,
                'visible' => true,
                'orden' => 7,
            ],
            [
                'clave' => 'contacto',
                'titulo' => 'Contáctanos',
                'subtitulo' => 'Estamos aquí para cuidar tu salud dental.',
                'contenido' => null,
                'imagen' => null,
                'visible' => true,
                'orden' => 8,
            ],
        ];

        foreach ($contenidos as $contenido) {
            ContenidoWeb::updateOrCreate(
                ['clave' => $contenido['clave']],
                $contenido
            );
        }
    }
}