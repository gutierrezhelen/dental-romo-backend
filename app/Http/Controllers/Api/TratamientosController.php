<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cita;
use App\Models\Mcd;
use App\Models\Paciente;
use App\Models\Tratamiento;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TratamientosController extends Controller
{
    /**
     * GET /api/doctora/tratamientos
     * Consultar tratamientos registrados.
     */
    public function index()
    {
        $tratamientos = Tratamiento::with([
            'paciente',
            'estatus',
            'cita',
            'mcd.usuario',
        ])
            ->orderByDesc('id_tratamiento')
            ->get();

        return response()->json($tratamientos, 200);
    }

    /**
     * GET /api/doctora/tratamientos/pacientes
     * Obtener pacientes para el formulario.
     */
    public function pacientes()
    {
        $pacientes = Paciente::query()
            ->orderBy('apellidos')
            ->orderBy('nombre')
            ->get();

        $resultado = $pacientes->map(function ($paciente) {
            $nombreCompleto = trim(
                $paciente->nombre . ' ' . $paciente->apellidos
            );

            return [
                'id' => $paciente->id_paciente,
                'id_paciente' => $paciente->id_paciente,
                'nombre' => $paciente->nombre,
                'apellidos' => $paciente->apellidos,
                'label' => $nombreCompleto,
                'nombre_completo' => $nombreCompleto,
            ];
        });

        return response()->json($resultado, 200);
    }

    /**
     * GET /api/doctora/tratamientos/citas
     * Obtener citas y sus pacientes.
     */
    public function citas(Request $request)
    {
        $consulta = Cita::with('paciente')
            ->orderByDesc('fecha')
            ->orderByDesc('hora');

        if ($request->filled('id_paciente')) {
            $consulta->where(
                'id_paciente',
                $request->input('id_paciente')
            );
        }

        $resultado = $consulta->get()->map(function ($cita) {
            $nombrePaciente = $cita->paciente
                ? trim(
                    $cita->paciente->nombre . ' ' .
                    $cita->paciente->apellidos
                )
                : 'Paciente no disponible';

            return [
                'id' => $cita->id_cita,
                'id_cita' => $cita->id_cita,
                'id_paciente' => $cita->id_paciente,
                'fecha' => $cita->fecha,
                'hora' => $cita->hora,
                'motivo' => $cita->motivo,
                'label' => $nombrePaciente . ' — ' .
                    $cita->fecha . ' ' .
                    substr((string) $cita->hora, 0, 5),
            ];
        });

        return response()->json($resultado, 200);
    }

    /**
     * POST /api/doctora/tratamientos
     * Registrar un tratamiento nuevo.
     */
    public function store(Request $request)
    {
        $datos = $request->validate([
            'id_paciente' => [
                'required',
                'integer',
                'exists:pacientes,id_paciente',
            ],

            'id_dentista' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:dentistas,id_dentista',
            ],

            'id_cita' => [
                'nullable',
                'integer',
                'exists:citas,id_cita',
            ],

            'nombre_tratamiento' => [
                'required',
                'string',
                'max:150',
            ],

            'descripcion' => ['nullable', 'string'],
            'diagnostico' => ['nullable', 'string'],

            'costo_total' => [
                'required',
                'numeric',
                'min:0',
                'max:99999999.99',
            ],

            'fecha_inicio' => ['required', 'date'],

            'fecha_fin' => [
                'nullable',
                'date',
                'after_or_equal:fecha_inicio',
            ],

            'id_estatus' => [
                'required',
                'integer',
                'exists:estatus,id_estatus',
            ],

            'observaciones' => ['nullable', 'string'],
        ]);

        // Comprobar que la cita pertenezca al paciente.
        if (!empty($datos['id_cita'])) {
            $cita = Cita::findOrFail($datos['id_cita']);

            if (
                (int) $cita->id_paciente !==
                (int) $datos['id_paciente']
            ) {
                throw ValidationException::withMessages([
                    'id_cita' => [
                        'La cita seleccionada no pertenece al paciente.',
                    ],
                ]);
            }
        }

        // Obtener el dentista indicado o seleccionar uno existente.
        $idDentista = $datos['id_dentista']
            ?? Mcd::query()->value('id_dentista');

        if (!$idDentista) {
            return response()->json([
                'message' =>
                    'No hay dentistas registrados. No se puede guardar el tratamiento sin asignar un dentista.',
            ], 422);
        }

        $tratamiento = Tratamiento::create([
            'id_paciente' => $datos['id_paciente'],
            'id_dentista' => $idDentista,
            'id_cita' => $datos['id_cita'] ?? null,
            'nombre_tratamiento' => $datos['nombre_tratamiento'],
            'descripcion' => $datos['descripcion'] ?? null,
            'diagnostico' => $datos['diagnostico'] ?? null,
            'costo_total' => $datos['costo_total'],
            'fecha_inicio' => $datos['fecha_inicio'],
            'fecha_fin' => $datos['fecha_fin'] ?? null,
            'id_estatus' => $datos['id_estatus'],
            'observaciones' => $datos['observaciones'] ?? null,
        ]);

        $tratamiento->load([
            'paciente',
            'estatus',
            'cita',
            'mcd.usuario',
        ]);

        return response()->json([
            'message' => 'Tratamiento registrado correctamente.',
            'tratamiento' => $tratamiento,
        ], 201);
    }

    /**
     * PUT /api/doctora/tratamientos/{id}
     * Actualizar un tratamiento existente.
     */
    public function update(Request $request, $id)
    {
        $tratamiento = Tratamiento::findOrFail($id);

        $datos = $request->validate([
            'id_paciente' => [
                'required',
                'integer',
                'exists:pacientes,id_paciente',
            ],

            'id_cita' => [
                'nullable',
                'integer',
                'exists:citas,id_cita',
            ],

            'nombre_tratamiento' => [
                'required',
                'string',
                'max:150',
            ],

            'descripcion' => ['nullable', 'string'],
            'diagnostico' => ['nullable', 'string'],

            'costo_total' => [
                'required',
                'numeric',
                'min:0',
                'max:99999999.99',
            ],

            'fecha_inicio' => ['required', 'date'],

            'fecha_fin' => [
                'nullable',
                'date',
                'after_or_equal:fecha_inicio',
            ],

            'id_estatus' => [
                'required',
                'integer',
                'exists:estatus,id_estatus',
            ],

            'observaciones' => ['nullable', 'string'],
        ]);

        // Verificar que la cita pertenezca al paciente seleccionado.
        if (!empty($datos['id_cita'])) {
            $cita = Cita::findOrFail($datos['id_cita']);

            if (
                (int) $cita->id_paciente !==
                (int) $datos['id_paciente']
            ) {
                throw ValidationException::withMessages([
                    'id_cita' => [
                        'La cita seleccionada no pertenece al paciente.',
                    ],
                ]);
            }
        }

        // Se conserva el dentista que ya tiene asignado.
        $tratamiento->update([
            'id_paciente' => $datos['id_paciente'],
            'id_cita' => $datos['id_cita'] ?? null,
            'nombre_tratamiento' => $datos['nombre_tratamiento'],
            'descripcion' => $datos['descripcion'] ?? null,
            'diagnostico' => $datos['diagnostico'] ?? null,
            'costo_total' => $datos['costo_total'],
            'fecha_inicio' => $datos['fecha_inicio'],
            'fecha_fin' => $datos['fecha_fin'] ?? null,
            'id_estatus' => $datos['id_estatus'],
            'observaciones' => $datos['observaciones'] ?? null,
        ]);

        $tratamiento->load([
            'paciente',
            'estatus',
            'cita',
            'mcd.usuario',
        ]);

        return response()->json([
            'message' => 'Tratamiento actualizado correctamente.',
            'tratamiento' => $tratamiento,
        ], 200);
    }
}