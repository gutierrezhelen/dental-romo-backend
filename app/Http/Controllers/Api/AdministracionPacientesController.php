<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Paciente;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;

class AdministracionPacientesController extends Controller
{
    /**
     * Listar todos los pacientes.
     */
    public function index()
    {
        $pacientes = Paciente::query()
            ->orderBy('apellidos')
            ->orderBy('nombre')
            ->get();

        return response()->json($pacientes, 200);
    }

    /**
     * Registrar un nuevo paciente.
     */
    public function store(Request $request)
    {
        $datos = $request->validate([
            'nombre' => 'required|string|max:100',
            'apellidos' => 'required|string|max:150',
            'fecha_nacimiento' => 'required|date|before_or_equal:today',
            'sexo' => 'required|string|max:20',
            'telefono' => 'required|string|max:20',
            'correo' => 'required|email|max:150',
            'direccion' => 'nullable|string|max:255',
        ]);

        $datos['fecha_registro'] = now()->toDateString();
        $datos['id_estatus'] = 1;

        $paciente = Paciente::create($datos);

        return response()->json([
            'message' => 'Paciente registrado correctamente.',
            'paciente' => $paciente,
        ], 201);
    }

    /**
     * Actualizar los datos de un paciente.
     */
    public function update(Request $request, $id)
    {
        $paciente = Paciente::find($id);

        if (!$paciente) {
            return response()->json([
                'message' => 'No se encontró el paciente.',
            ], 404);
        }

        $datos = $request->validate([
            'nombre' => 'required|string|max:100',
            'apellidos' => 'required|string|max:150',
            'fecha_nacimiento' => 'required|date|before_or_equal:today',
            'sexo' => 'required|string|max:20',
            'telefono' => 'required|string|max:20',
            'correo' => 'required|email|max:150',
            'direccion' => 'nullable|string|max:255',
        ]);

        $paciente->update($datos);

        return response()->json([
            'message' => 'Paciente actualizado correctamente.',
            'paciente' => $paciente->fresh(),
        ], 200);
    }

    /**
     * Inactivar un paciente sin eliminar su información.
     */
    public function desactivar($id)
    {
        $paciente = Paciente::find($id);

        if (!$paciente) {
            return response()->json([
                'message' => 'No se encontró el paciente.',
            ], 404);
        }

        $paciente->id_estatus = 2;
        $paciente->save();

        return response()->json([
            'message' => 'Paciente inactivado correctamente.',
            'paciente' => $paciente->fresh(),
        ], 200);
    }

    /**
     * Activar nuevamente un paciente inactivo.
     */
    public function activar($id)
    {
        $paciente = Paciente::find($id);

        if (!$paciente) {
            return response()->json([
                'message' => 'No se encontró el paciente.',
            ], 404);
        }

        $paciente->id_estatus = 1;
        $paciente->save();

        return response()->json([
            'message' => 'Paciente activado correctamente.',
            'paciente' => $paciente->fresh(),
        ], 200);
    }

    /**
     * Eliminar definitivamente un paciente.
     */
    public function destroy($id)
    {
        $paciente = Paciente::find($id);

        if (!$paciente) {
            return response()->json([
                'message' => 'No se encontró el paciente.',
            ], 404);
        }

        try {
            $paciente->delete();

            return response()->json([
                'message' => 'Paciente eliminado correctamente.',
            ], 200);
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'No se puede eliminar al paciente porque tiene citas, expedientes u otros registros relacionados. Puedes inactivarlo para conservar su información.',
            ], 409);
        }
    }
}
