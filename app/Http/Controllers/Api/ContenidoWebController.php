<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContenidoWeb;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ContenidoWebController extends Controller
{
    /**
     * Consulta pública: devuelve únicamente los apartados activos.
     * Los registros y sus imágenes se conservan en la base de datos.
     */
    public function index()
    {
        $contenidos = ContenidoWeb::with('imagenes')
            ->where('visible', true)
            ->orderBy('orden')
            ->orderBy('id_contenido')
            ->get();

        return response()->json($contenidos, 200);
    }

    /**
     * Consulta administrativa: devuelve todos los apartados,
     * incluidos los que están ocultos, para permitir reactivarlos.
     */
    public function administrar()
    {
        $contenidos = ContenidoWeb::with('imagenes')
            ->orderBy('orden')
            ->orderBy('id_contenido')
            ->get();

        return response()->json($contenidos, 200);
    }

    /** Actualizar texto y visibilidad de una sección. */
    public function actualizar(Request $request, $clave)
    {
        $contenido = ContenidoWeb::where('clave', $clave)->first();

        if (!$contenido) {
            return response()->json([
                'message' => 'El contenido solicitado no existe.'
            ], 404);
        }

        $datosValidados = $request->validate([
            'titulo' => 'nullable|string|max:255',
            'subtitulo' => 'nullable|string',
            'titulo_secundario' => 'nullable|string|max:255',
            'contenido' => 'nullable|string',
            'imagen' => 'nullable|string|max:255',
            'visible' => 'nullable|boolean',
            'orden' => 'nullable|integer',
        ]);

        $contenido->update($datosValidados);

        return response()->json([
            'message' => 'Contenido actualizado correctamente.',
            'contenido' => $contenido->fresh('imagenes')
        ], 200);
    }

    /**
     * Compatibilidad con el endpoint anterior de imagen única.
     * Se conserva para no romper otras integraciones del CMS.
     */
    public function subirImagen(Request $request, $clave)
    {
        $contenido = ContenidoWeb::where('clave', $clave)->first();

        if (!$contenido) {
            return response()->json([
                'message' => 'El contenido solicitado no existe.'
            ], 404);
        }

        // Nosotros utiliza una sola fotografía y solo admite JPG, JPEG y PNG.
        // Hero conserva los formatos que ya utilizaba su carrusel.
        $reglaFormato = $clave === 'nosotros'
            ? 'mimes:jpg,jpeg,png'
            : 'mimes:jpeg,png,jpg,webp';

        $request->validate([
            'imagen' => 'required|image|' . $reglaFormato . '|max:5120',
        ]);

        $carpetaImagen = $clave === 'hero'
            ? 'web/contenido/hero'
            : ($clave === 'nosotros' ? 'web/contenido/nosotros' : 'web/contenido');

        $rutaImagen = $request->file('imagen')->store($carpetaImagen, 'public');
        $rutasAnteriores = [];

        if ($clave === 'hero') {
            // Compatibilidad: el endpoint antiguo reemplaza la primera foto del carrusel.
            $primeraImagen = $contenido->imagenes()->orderBy('orden')->orderBy('id_imagen')->first();
            $rutaAnterior = $primeraImagen?->ruta ?: $contenido->imagen;

            if ($primeraImagen) {
                $primeraImagen->update(['ruta' => $rutaImagen]);
            } else {
                $contenido->imagenes()->create([
                    'ruta' => $rutaImagen,
                    'orden' => 0,
                ]);
            }

            $contenido->update(['imagen' => $rutaImagen]);

            if ($rutaAnterior) {
                $rutasAnteriores[] = $rutaAnterior;
            }
        } elseif ($clave === 'nosotros') {
            // Limpia registros del antiguo carrusel y deja la fotografía en contenido_web.imagen.
            $rutasAnteriores = $contenido->imagenes()->pluck('ruta')->filter()->all();
            if ($contenido->imagen) {
                $rutasAnteriores[] = $contenido->imagen;
            }

            DB::transaction(function () use ($contenido, $rutaImagen) {
                $contenido->imagenes()->delete();
                $contenido->update(['imagen' => $rutaImagen]);
            });
        } else {
            if ($contenido->imagen) {
                $rutasAnteriores[] = $contenido->imagen;
            }
            $contenido->update(['imagen' => $rutaImagen]);
        }

        // Elimina archivos anteriores después de guardar la nueva ruta.
        foreach (array_unique($rutasAnteriores) as $rutaAnterior) {
            if (
                $rutaAnterior &&
                $rutaAnterior !== $rutaImagen &&
                Storage::disk('public')->exists($rutaAnterior)
            ) {
                Storage::disk('public')->delete($rutaAnterior);
            }
        }

        return response()->json([
            'message' => 'Imagen subida correctamente.',
            'ruta' => $rutaImagen,
            'url' => Storage::disk('public')->url($rutaImagen),
            'contenido' => $contenido->fresh('imagenes')
        ], 200);
    }

    /** Eliminar la fotografía única de la sección Nosotros. */
    public function eliminarImagenUnica()
    {
        $contenido = ContenidoWeb::where('clave', 'nosotros')->first();

        if (!$contenido) {
            return response()->json([
                'message' => 'El contenido solicitado no existe.'
            ], 404);
        }

        // Reúne la imagen actual y cualquier registro heredado del antiguo carrusel.
        $rutasAnteriores = $contenido->imagenes()->pluck('ruta')->filter()->all();
        if ($contenido->imagen) {
            $rutasAnteriores[] = $contenido->imagen;
        }

        DB::transaction(function () use ($contenido) {
            $contenido->imagenes()->delete();
            $contenido->update(['imagen' => null]);
        });

        foreach (array_unique($rutasAnteriores) as $rutaAnterior) {
            if ($rutaAnterior && Storage::disk('public')->exists($rutaAnterior)) {
                Storage::disk('public')->delete($rutaAnterior);
            }
        }

        return response()->json([
            'message' => 'La fotografía de Nosotros se eliminó correctamente.',
            'contenido' => $contenido->fresh('imagenes'),
        ], 200);
    }

    /** Agregar una o varias imágenes sin superar cuatro en total. */
    public function agregarImagenesHero(Request $request)
    {
        $datos = $request->validate([
            'imagenes' => 'required|array|min:1|max:4',
            'imagenes.*' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        $hero = $this->obtenerHero();
        if (!$hero) {
            return response()->json(['message' => 'No existe la sección Hero.'], 404);
        }

        $this->asegurarImagenHeroInicial($hero);
        $cantidadActual = $hero->imagenes()->count();
        $cantidadNueva = count($datos['imagenes']);

        if (($cantidadActual + $cantidadNueva) > 4) {
            return response()->json([
                'message' => 'El carrusel admite un máximo de cuatro imágenes. Actualmente tienes ' . $cantidadActual . '.'
            ], 422);
        }

        $rutasCreadas = [];
        try {
            DB::transaction(function () use ($hero, $datos, &$rutasCreadas, $cantidadActual) {
                foreach ($datos['imagenes'] as $indice => $archivo) {
                    $ruta = $archivo->store('web/contenido/hero', 'public');
                    $rutasCreadas[] = $ruta;

                    $hero->imagenes()->create([
                        'ruta' => $ruta,
                        'orden' => $cantidadActual + $indice,
                    ]);
                }
            });
        } catch (\Throwable $error) {
            foreach ($rutasCreadas as $ruta) {
                Storage::disk('public')->delete($ruta);
            }
            throw $error;
        }

        return response()->json([
            'message' => 'Las imágenes se agregaron correctamente.',
            'imagenes' => $hero->fresh()->imagenes,
        ], 201);
    }

    /** Reemplazar una imagen concreta del carrusel. */
    public function reemplazarImagenHero(Request $request, $id)
    {
        $datos = $request->validate([
            'imagen' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        $hero = $this->obtenerHero();
        if (!$hero) {
            return response()->json(['message' => 'No existe la sección Hero.'], 404);
        }

        $imagen = $hero->imagenes()->where('id_imagen', $id)->first();
        if (!$imagen) {
            return response()->json(['message' => 'La imagen solicitada no existe en el carrusel.'], 404);
        }

        $rutaAnterior = $imagen->ruta;
        $rutaNueva = $datos['imagen']->store('web/contenido/hero', 'public');

        $imagen->update(['ruta' => $rutaNueva]);

        if ($rutaAnterior && Storage::disk('public')->exists($rutaAnterior)) {
            Storage::disk('public')->delete($rutaAnterior);
        }

        return response()->json([
            'message' => 'La imagen se reemplazó correctamente.',
            'imagenes' => $hero->fresh()->imagenes,
        ], 200);
    }

    /** Eliminar una imagen individual del carrusel. */
    public function eliminarImagenHero($id)
    {
        $hero = $this->obtenerHero();
        if (!$hero) {
            return response()->json(['message' => 'No existe la sección Hero.'], 404);
        }

        $imagen = $hero->imagenes()->where('id_imagen', $id)->first();
        if (!$imagen) {
            return response()->json(['message' => 'La imagen solicitada no existe en el carrusel.'], 404);
        }

        $ruta = $imagen->ruta;
        $imagen->delete();

        if ($ruta && Storage::disk('public')->exists($ruta)) {
            Storage::disk('public')->delete($ruta);
        }

        // Si se eliminó la última imagen, también limpiamos el campo legado.
        if ($hero->imagenes()->count() === 0 && $hero->imagen) {
            if (Storage::disk('public')->exists($hero->imagen)) {
                Storage::disk('public')->delete($hero->imagen);
            }
            $hero->update(['imagen' => null]);
        }

        $this->normalizarOrdenHero($hero);

        return response()->json([
            'message' => 'La imagen se eliminó correctamente.',
            'imagenes' => $hero->fresh()->imagenes,
        ], 200);
    }

    /** Reemplazar todas las imágenes por el conjunto seleccionado (1 a 4). */
    public function reemplazarTodasImagenesHero(Request $request)
    {
        $datos = $request->validate([
            'imagenes' => 'required|array|min:1|max:4',
            'imagenes.*' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        $hero = $this->obtenerHero();
        if (!$hero) {
            return response()->json(['message' => 'No existe la sección Hero.'], 404);
        }

        $rutasAnteriores = $hero->imagenes()->pluck('ruta')->filter()->all();
        if ($hero->imagen) {
            $rutasAnteriores[] = $hero->imagen;
        }

        $rutasNuevas = [];
        try {
            DB::transaction(function () use ($hero, $datos, &$rutasNuevas) {
                $hero->imagenes()->delete();
                $hero->update(['imagen' => null]);

                foreach ($datos['imagenes'] as $indice => $archivo) {
                    $ruta = $archivo->store('web/contenido/hero', 'public');
                    $rutasNuevas[] = $ruta;

                    $hero->imagenes()->create([
                        'ruta' => $ruta,
                        'orden' => $indice,
                    ]);
                }
            });
        } catch (\Throwable $error) {
            foreach ($rutasNuevas as $ruta) {
                Storage::disk('public')->delete($ruta);
            }
            throw $error;
        }

        foreach (array_unique($rutasAnteriores) as $rutaAnterior) {
            if ($rutaAnterior && Storage::disk('public')->exists($rutaAnterior)) {
                Storage::disk('public')->delete($rutaAnterior);
            }
        }

        return response()->json([
            'message' => 'El carrusel se reemplazó correctamente.',
            'imagenes' => $hero->fresh()->imagenes,
        ], 200);
    }

    /** Eliminar todas las imágenes del carrusel. */
    public function eliminarTodasImagenesHero()
    {
        $hero = $this->obtenerHero();
        if (!$hero) {
            return response()->json(['message' => 'No existe la sección Hero.'], 404);
        }

        $imagenes = $hero->imagenes()->get();
        foreach ($imagenes as $imagen) {
            if ($imagen->ruta && Storage::disk('public')->exists($imagen->ruta)) {
                Storage::disk('public')->delete($imagen->ruta);
            }
            $imagen->delete();
        }

        if ($hero->imagen && Storage::disk('public')->exists($hero->imagen)) {
            Storage::disk('public')->delete($hero->imagen);
        }
        $hero->update(['imagen' => null]);

        return response()->json([
            'message' => 'Se eliminaron todas las imágenes del carrusel.',
            'imagenes' => [],
        ], 200);
    }


    /** Agregar fotografías de las instalaciones (máximo cuatro). */
    public function agregarImagenesInstalaciones(Request $request)
    {
        $datos = $request->validate([
            'imagenes' => 'required|array|min:1|max:4',
            'imagenes.*' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        $seccion = $this->obtenerInstalaciones();
        if (!$seccion) {
            return response()->json(['message' => 'No existe la sección de Instalaciones (clave consejos) en contenido_web.'], 404);
        }

        $cantidadActual = $seccion->imagenes()->count();
        if ($cantidadActual + count($datos['imagenes']) > 4) {
            return response()->json([
                'message' => 'El carrusel de instalaciones admite un máximo de cuatro fotografías. Actualmente tienes ' . $cantidadActual . '.'
            ], 422);
        }

        $rutasCreadas = [];
        try {
            DB::transaction(function () use ($seccion, $datos, &$rutasCreadas, $cantidadActual) {
                foreach ($datos['imagenes'] as $indice => $archivo) {
                    $ruta = $archivo->store('web/contenido/instalaciones', 'public');
                    $rutasCreadas[] = $ruta;
                    $seccion->imagenes()->create([
                        'ruta' => $ruta,
                        'orden' => $cantidadActual + $indice,
                    ]);
                }
            });
        } catch (\Throwable $error) {
            foreach ($rutasCreadas as $ruta) {
                Storage::disk('public')->delete($ruta);
            }
            throw $error;
        }

        return response()->json([
            'message' => 'Las fotografías de instalaciones se agregaron correctamente.',
            'imagenes' => $seccion->fresh()->imagenes,
        ], 201);
    }

    /** Reemplazar una fotografía específica de instalaciones. */
    public function reemplazarImagenInstalaciones(Request $request, $id)
    {
        $datos = $request->validate([
            'imagen' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        $seccion = $this->obtenerInstalaciones();
        if (!$seccion) {
            return response()->json(['message' => 'No existe la sección de Instalaciones.'], 404);
        }

        $imagen = $seccion->imagenes()->where('id_imagen', $id)->first();
        if (!$imagen) {
            return response()->json(['message' => 'La fotografía solicitada no existe en Instalaciones.'], 404);
        }

        $rutaAnterior = $imagen->ruta;
        $rutaNueva = $datos['imagen']->store('web/contenido/instalaciones', 'public');
        $imagen->update(['ruta' => $rutaNueva]);

        if ($rutaAnterior && Storage::disk('public')->exists($rutaAnterior)) {
            Storage::disk('public')->delete($rutaAnterior);
        }

        return response()->json([
            'message' => 'La fotografía de instalaciones se reemplazó correctamente.',
            'imagenes' => $seccion->fresh()->imagenes,
        ], 200);
    }

    /** Eliminar una fotografía de instalaciones. */
    public function eliminarImagenInstalaciones($id)
    {
        $seccion = $this->obtenerInstalaciones();
        if (!$seccion) {
            return response()->json(['message' => 'No existe la sección de Instalaciones.'], 404);
        }

        $imagen = $seccion->imagenes()->where('id_imagen', $id)->first();
        if (!$imagen) {
            return response()->json(['message' => 'La fotografía solicitada no existe en Instalaciones.'], 404);
        }

        $ruta = $imagen->ruta;
        $imagen->delete();

        if ($ruta && Storage::disk('public')->exists($ruta)) {
            Storage::disk('public')->delete($ruta);
        }

        $seccion->imagenes()->orderBy('orden')->orderBy('id_imagen')->get()
            ->values()
            ->each(function ($item, $indice) {
                if ((int) $item->orden !== $indice) {
                    $item->update(['orden' => $indice]);
                }
            });

        return response()->json([
            'message' => 'La fotografía de instalaciones se eliminó correctamente.',
            'imagenes' => $seccion->fresh()->imagenes,
        ], 200);
    }

    /**
     * Guarda de forma conjunta el borrador del carrusel de Instalaciones:
     * descripciones, sustitución de archivos, altas y bajas.
     * Nada se modifica hasta que el CMS llama a este método desde Guardar cambios.
     */
    public function guardarCarruselInstalaciones(Request $request)
    {
        $request->validate([
            'imagenes_actuales' => 'required|string',
            'imagenes_nuevas' => 'sometimes|array|max:4',
            'imagenes_nuevas.*' => 'image|mimes:jpeg,png,jpg,webp|max:5120',
            'descripciones_nuevas' => 'sometimes|array',
            'descripciones_nuevas.*' => 'nullable|string|max:1000',
            'reemplazos' => 'sometimes|array',
            'reemplazos.*' => 'image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        $seccion = $this->obtenerInstalaciones();
        if (!$seccion) {
            return response()->json(['message' => 'No existe la sección de Instalaciones.'], 404);
        }

        $imagenesActuales = json_decode($request->input('imagenes_actuales'), true);
        if (!is_array($imagenesActuales)) {
            return response()->json(['message' => 'La información de las fotografías no tiene un formato válido.'], 422);
        }

        $imagenesNuevas = $request->file('imagenes_nuevas', []);
        $reemplazos = $request->file('reemplazos', []);
        $descripcionesNuevas = $request->input('descripciones_nuevas', []);

        if (!is_array($imagenesNuevas)) $imagenesNuevas = [];
        if (!is_array($reemplazos)) $reemplazos = [];
        if (!is_array($descripcionesNuevas)) $descripcionesNuevas = [];

        if (count($imagenesActuales) + count($imagenesNuevas) > 4) {
            return response()->json(['message' => 'El carrusel de Instalaciones admite un máximo de cuatro fotografías.'], 422);
        }

        $registrosActuales = $seccion->imagenes()->get()->keyBy('id_imagen');
        $idsConservados = [];
        foreach ($imagenesActuales as $item) {
            if (!is_array($item) || empty($item['id_imagen'])) {
                return response()->json(['message' => 'Hay una fotografía actual con información incompleta.'], 422);
            }
            $id = (int) $item['id_imagen'];
            if (!$registrosActuales->has($id) || in_array($id, $idsConservados, true)) {
                return response()->json(['message' => 'Una de las fotografías ya no existe o no pertenece a Instalaciones. Actualiza el formulario e inténtalo nuevamente.'], 422);
            }
            $idsConservados[] = $id;
        }

        $rutasNuevas = [];
        $rutasAnteriores = [];
        $rutasReemplazo = [];
        $imagenesNuevasCreadas = [];

        // Validar todas las claves antes de almacenar archivos para evitar archivos huérfanos.
        foreach (array_keys($reemplazos) as $id) {
            $id = (int) $id;
            if (!$registrosActuales->has($id) || !in_array($id, $idsConservados, true)) {
                return response()->json(['message' => 'El reemplazo seleccionado no corresponde a una fotografía activa.'], 422);
            }
        }

        try {
            // Guardar primero archivos nuevos y de reemplazo; si la transacción falla, se limpian.
            foreach ($reemplazos as $id => $archivo) {
                $id = (int) $id;
                $ruta = $archivo->store('web/contenido/instalaciones', 'public');
                $rutasNuevas[] = $ruta;
                $rutasReemplazo[$id] = $ruta;
            }

            foreach ($imagenesNuevas as $archivo) {
                $ruta = $archivo->store('web/contenido/instalaciones', 'public');
                $rutasNuevas[] = $ruta;
                $imagenesNuevasCreadas[] = $ruta;
            }

            DB::transaction(function () use (
                $seccion,
                $registrosActuales,
                $imagenesActuales,
                $idsConservados,
                $rutasReemplazo,
                $imagenesNuevasCreadas,
                $descripcionesNuevas,
                &$rutasAnteriores
            ) {
                // Las fotografías omitidas del borrador se eliminan al guardar.
                foreach ($registrosActuales as $id => $registro) {
                    if (!in_array((int) $id, $idsConservados, true)) {
                        if ($registro->ruta) $rutasAnteriores[] = $registro->ruta;
                        $registro->delete();
                    }
                }

                // Actualizar texto, orden y, cuando corresponda, archivo de cada fotografía existente.
                foreach ($imagenesActuales as $indice => $item) {
                    $id = (int) $item['id_imagen'];
                    $registro = $registrosActuales->get($id);
                    $datos = [
                        'descripcion' => trim((string) ($item['descripcion'] ?? '')),
                        'orden' => $indice,
                    ];

                    if (isset($rutasReemplazo[$id])) {
                        if ($registro->ruta) $rutasAnteriores[] = $registro->ruta;
                        $datos['ruta'] = $rutasReemplazo[$id];
                    }
                    $registro->update($datos);
                }

                // Crear cada fotografía nueva con la descripción correspondiente.
                foreach ($imagenesNuevasCreadas as $indice => $ruta) {
                    $seccion->imagenes()->create([
                        'ruta' => $ruta,
                        'descripcion' => trim((string) ($descripcionesNuevas[$indice] ?? '')),
                        'orden' => count($imagenesActuales) + $indice,
                    ]);
                }

                $primeraImagen = $seccion->imagenes()->orderBy('orden')->orderBy('id_imagen')->first();
                $seccion->update(['imagen' => $primeraImagen?->ruta]);
            });
        } catch (\Throwable $error) {
            foreach ($rutasNuevas as $ruta) {
                if (Storage::disk('public')->exists($ruta)) Storage::disk('public')->delete($ruta);
            }
            throw $error;
        }

        // Eliminar archivos sustituidos o quitados solo después de confirmar la transacción.
        foreach (array_unique($rutasAnteriores) as $rutaAnterior) {
            if ($rutaAnterior && Storage::disk('public')->exists($rutaAnterior)) {
                Storage::disk('public')->delete($rutaAnterior);
            }
        }

        return response()->json([
            'message' => 'Las fotografías y descripciones de Instalaciones se guardaron correctamente.',
            'imagenes' => $seccion->fresh()->imagenes,
        ], 200);
    }

    /** La sección se conserva con la clave histórica "consejos" para no requerir migraciones. */
    private function obtenerInstalaciones()
    {
        return ContenidoWeb::where('clave', 'consejos')->first();
    }

    private function obtenerHero()
    {
        return ContenidoWeb::where('clave', 'hero')->first();
    }

    /** Compatibilidad defensiva si el registro antiguo aún no fue migrado. */
    private function asegurarImagenHeroInicial(ContenidoWeb $hero): void
    {
        if ($hero->imagenes()->count() === 0 && $hero->imagen) {
            $hero->imagenes()->create([
                'ruta' => $hero->imagen,
                'orden' => 0,
            ]);
        }
    }

    private function normalizarOrdenHero(ContenidoWeb $hero): void
    {
        $hero->imagenes()->orderBy('orden')->orderBy('id_imagen')->get()
            ->values()
            ->each(function ($imagen, $indice) {
                if ($imagen->orden !== $indice) {
                    $imagen->update(['orden' => $indice]);
                }
            });
    }
}
