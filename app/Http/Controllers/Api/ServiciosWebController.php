<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ServicioWeb;
use App\Models\ContenidoWeb;
use Illuminate\Http\Request;

class ServiciosWebController extends Controller
{
    /** Listado público: solo muestra tratamientos si la sección está activa. */
    public function index()
    {
        $seccionServicios = ContenidoWeb::where('clave', 'servicios')->first();

        // Si la sección no existe o está desactivada, no se publica ningún tratamiento.
        if (!$seccionServicios || !$seccionServicios->visible) {
            return response()->json([], 200);
        }

        return response()->json(
            ServicioWeb::where('visible', true)
                ->orderBy('orden')
                ->orderBy('id_servicio_web')
                ->get(),
            200
        );
    }

    /** Listado completo para el administrador de la doctora. */
    public function administrar()
    {
        return response()->json(
            ServicioWeb::orderBy('orden')
                ->orderBy('id_servicio_web')
                ->get(),
            200
        );
    }

    /** Registrar un nuevo tratamiento. */
    public function store(Request $request)
    {
        $datos = $request->validate([
            'categoria' => 'required|string|max:120',
            'nombre' => 'required|string|max:180',
            'descripcion' => 'nullable|string|max:1000',
            'visible' => 'sometimes|boolean',
        ]);

        $datos['orden'] = (ServicioWeb::max('orden') ?? -1) + 1;
        $datos['visible'] = $datos['visible'] ?? true;

        $servicio = ServicioWeb::create($datos);

        return response()->json([
            'message' => 'El tratamiento se agregó correctamente.',
            'servicio' => $servicio,
        ], 201);
    }

    /** Modificar un tratamiento existente. */
    public function update(Request $request, $id)
    {
        $servicio = ServicioWeb::find($id);

        if (!$servicio) {
            return response()->json(['message' => 'El tratamiento solicitado no existe.'], 404);
        }

        $datos = $request->validate([
            'categoria' => 'required|string|max:120',
            'nombre' => 'required|string|max:180',
            'descripcion' => 'nullable|string|max:1000',
            'visible' => 'sometimes|boolean',
        ]);

        $servicio->update($datos);

        return response()->json([
            'message' => 'El tratamiento se actualizó correctamente.',
            'servicio' => $servicio->fresh(),
        ], 200);
    }

    /** Eliminar un tratamiento. */
    public function destroy($id)
    {
        $servicio = ServicioWeb::find($id);

        if (!$servicio) {
            return response()->json(['message' => 'El tratamiento solicitado no existe.'], 404);
        }

        $servicio->delete();

        return response()->json([
            'message' => 'El tratamiento se eliminó correctamente.',
        ], 200);
    }
}
