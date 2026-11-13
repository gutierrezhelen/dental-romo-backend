<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cita;
use App\Models\Paciente;
use Illuminate\Http\Request;

class DoctoraController extends Controller
{
    /**
     * GET /api/doctora/citas
     * Lista las citas junto con el paciente y su estado.
     */
    public function listarCitas()
    {
        $citas = Cita::with(['paciente', 'estatus'])
            ->orderBy('fecha', 'desc')
            ->orderBy('hora', 'asc')
            ->get();

        return response()->json($citas, 200);
    }

    /**
     * GET /api/doctora/pacientes
     * Lista los pacientes para los selectores de React.
     */
    public function listarPacientes()
    {
        $pacientes = Paciente::all()->map(function ($paciente) {
            return [
                'id'              => $paciente->id_paciente,
                'id_paciente'     => $paciente->id_paciente,
                'nombre'          => $paciente->nombre,
                'apellidos'       => $paciente->apellidos,
                'label'           => trim(
                    $paciente->nombre . ' ' . $paciente->apellidos
                ),
                'nombre_completo' => trim(
                    $paciente->nombre . ' ' . $paciente->apellidos
                ),
            ];
        });

        return response()->json($pacientes, 200);
    }

    /**
     * POST /api/doctora/citas
     * Registra una nueva cita con estado Pendiente.
     *
     * IDs confirmados en public.estatus:
     * 1 = Activo
     * 2 = Inactivo
     * 3 = Pendiente
     * 4 = Cancelado
     * 5 = Finalizado
     */
    public function crearCita(Request $request)
    {
        $datos = $request->validate([
            'id_paciente'   => 'required|exists:pacientes,id_paciente',
            'fecha'         => 'required|date',
            'hora'          => 'required',
            'motivo'        => 'required|string',
            'observaciones' => 'nullable|string',
        ]);

        $idDentista = $request->input('id_dentista', 1);

        $cita = Cita::create([
            'id_paciente'   => $datos['id_paciente'],
            'id_dentista'   => $idDentista,
            'fecha'         => $datos['fecha'],
            'hora'          => $datos['hora'],
            'motivo'        => $datos['motivo'],
            'observaciones' => $datos['observaciones'] ?? null,
            'id_estatus'    => 3,
        ]);

        $cita->load(['paciente', 'estatus']);

        return response()->json([
            'message' => 'Cita agendada correctamente.',
            'cita'    => $cita,
        ], 201);
    }

    /**
     * PUT /api/doctora/citas/{id}
     * Actualiza el estado de una cita.
     *
     * Flujo permitido:
     * Pendiente (3) -> Activo (1) o Cancelado (4).
     * Activo (1) -> Finalizado (5).
     */
    public function actualizarCita(Request $request, $id)
    {
        $datos = $request->validate([
            'id_estatus' => 'required|integer|in:1,3,4,5',
        ]);

        $cita = Cita::findOrFail($id);

        $estadoActual = (int) $cita->id_estatus;
        $nuevoEstado = (int) $datos['id_estatus'];

        $transicionesPermitidas = [
            3 => [1, 4],
            1 => [5],
        ];

        if (
            !isset($transicionesPermitidas[$estadoActual]) ||
            !in_array(
                $nuevoEstado,
                $transicionesPermitidas[$estadoActual],
                true
            )
        ) {
            return response()->json([
                'message' => 'No se puede realizar ese cambio de estado.',
            ], 422);
        }

        $cita->id_estatus = $nuevoEstado;
        $cita->save();

        $cita->load(['paciente', 'estatus']);

        return response()->json([
            'message' => 'Estado de la cita actualizado correctamente.',
            'cita'    => $cita,
        ], 200);
    }
}
