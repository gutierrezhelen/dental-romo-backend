<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Paciente;
use App\Models\Expediente;
use App\Models\HistorialClinico;
use App\Models\Tratamiento;
use App\Models\Cita;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ExpedientesController extends Controller
{
    /**
     * Obtener el expediente, historial clínico,
     * tratamientos y citas de un paciente.
     */
    public function obtenerExpediente($id)
    {
        try {
            // Buscar al paciente.
            $paciente = Paciente::find($id);

            if (!$paciente) {
                return response()->json([
                    'mensaje' => 'El paciente no existe.'
                ], 404);
            }

            // Buscar o crear el expediente del paciente.
            $expediente = Expediente::firstOrCreate(
                [
                    'id_paciente' => $paciente->id_paciente
                ],
                [
                    'fecha_apertura' => now(),
                    'observaciones_generales' => null,
                    'id_estatus' => 1
                ]
            );

            // Cargar datos del paciente y estatus.
            $expediente->load([
                'paciente',
                'estatus'
            ]);

            // Obtener el historial clínico y el usuario
            // que registró cada nota.
            $historiales = $expediente->historiales()
                ->with('usuario')
                ->orderByDesc('fecha_registro')
                ->orderByDesc('id_historial')
                ->get();

            // Obtener tratamientos del paciente.
            $tratamientos = Tratamiento::with([
                'paciente',
                'estatus',
                'cita',
                'mcd.usuario'
            ])
                ->where(
                    'id_paciente',
                    $paciente->id_paciente
                )
                ->orderByDesc('id_tratamiento')
                ->get();

            // Obtener citas del paciente.
            $citas = Cita::with([
                'paciente',
                'estatus',
                'dentista'
            ])
                ->where(
                    'id_paciente',
                    $paciente->id_paciente
                )
                ->orderByDesc('fecha')
                ->orderByDesc('hora')
                ->get();

            return response()->json([
                'mensaje' => 'Expediente obtenido correctamente.',
                'expediente' => $expediente,
                'historiales' => $historiales,
                'tratamientos' => $tratamientos,
                'citas' => $citas
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'mensaje' => 'Ocurrió un error al obtener el expediente.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Guardar una nota clínica independiente
     * dentro del expediente del paciente.
     */
    public function agregarNotaPaciente(Request $request, $id)
    {
        try {
            // Buscar al paciente.
            $paciente = Paciente::find($id);

            if (!$paciente) {
                return response()->json([
                    'mensaje' => 'El paciente no existe.'
                ], 404);
            }

            // Validar la nota recibida desde React.
            $request->validate([
                'nota' => 'required|string|max:5000'
            ]);

            // Obtener el acceso autenticado.
            $acceso = $request->user();

            if (!$acceso) {
                return response()->json([
                    'mensaje' => 'No se encontró un usuario autenticado.'
                ], 401);
            }

            /*
             * Obtener el usuario relacionado con el acceso.
             *
             * La tabla acceso utiliza id_acceso.
             * La tabla usuarios utiliza id_usuario.
             */
            $usuario = $acceso->usuario;

            if (!$usuario) {
                return response()->json([
                    'mensaje' => 'El acceso autenticado no tiene un usuario relacionado en la tabla usuarios.'
                ], 422);
            }

            // Obtener el identificador correcto de la tabla usuarios.
            $idUsuario = $usuario->id_usuario;

            // Limpiar la nota.
            $nota = trim($request->input('nota'));

            // Evitar guardar notas vacías.
            if ($nota === '') {
                return response()->json([
                    'mensaje' => 'La nota clínica no puede estar vacía.'
                ], 422);
            }

            // Buscar o crear el expediente del paciente.
            $expediente = Expediente::firstOrCreate(
                [
                    'id_paciente' => $paciente->id_paciente
                ],
                [
                    'fecha_apertura' => now(),
                    'observaciones_generales' => null,
                    'id_estatus' => 1
                ]
            );

            /*
             * Guardar la nota clínica.
             *
             * La nota se almacena en notas_clinicas.
             * El campo observaciones no se utiliza.
             */
            $historial = HistorialClinico::create([
                'id_expediente' => $expediente->id_expediente,
                'id_cita' => null,
                'id_usuario' => $idUsuario,
                'fecha_registro' => now(),
                'motivo_consulta' => 'Nota clínica',
                'antecedentes_medicos' => null,
                'alergias' => null,
                'medicamentos' => null,
                'diagnostico' => null,
                'observaciones' => null,
                'notas_clinicas' => $nota
            ]);

            // Cargar al usuario que registró la nota.
            $historial->load('usuario');

            return response()->json([
                'mensaje' => 'La nota clínica se guardó correctamente.',
                'nota' => $historial
            ], 201);

        } catch (ValidationException $e) {
            throw $e;

        } catch (\Exception $e) {
            return response()->json([
                'mensaje' => 'Ocurrió un error al guardar la nota clínica.',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
