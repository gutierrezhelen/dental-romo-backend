<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cita;
use App\Models\Mcd;
use App\Models\Paciente;
use App\Models\Tratamiento;
use App\Services\SmsMasivosService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class TratamientosController extends Controller
{
    /**
     * GET /api/doctora/tratamientos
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

                // NUEVO: incluir el estado del paciente.
                'id_estatus' => $paciente->id_estatus,

                'label' => $nombreCompleto,
                'nombre_completo' => $nombreCompleto,
            ];
        });

        return response()->json($resultado, 200);
    }

    /**
     * GET /api/doctora/tratamientos/citas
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

                // NUEVO: únicamente permitir pacientes activos.
                Rule::exists('pacientes', 'id_paciente')
                    ->where('id_estatus', 1),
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
        $cita = null;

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

        /*
         * Obtener el dentista indicado.
         * Si no se indicó, utilizar el dentista de la cita.
         * Si tampoco hay cita relacionada, conservar el respaldo
         * del primer dentista registrado en Mcd.
         */
        $idDentista = $datos['id_dentista']
            ?? $cita?->id_dentista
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

        // Registrar notificación automática en la base de datos.
        $this->registrarNotificacionTratamiento(
            $tratamiento,
            'registrado'
        );

        // Enviar SMS al paciente y a la doctora.
        $this->notificarTratamiento($tratamiento, 'registrado');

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
        $cita = null;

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

        /*
         * NUEVO:
         * Si se seleccionó una cita, obtener su dentista.
         * Si no hay cita relacionada, conservar el dentista
         * que ya tenía asignado el tratamiento.
         */
        $idDentista = $cita?->id_dentista
            ?? $tratamiento->id_dentista;

        // Actualizar los datos del tratamiento.
        $tratamiento->update([
            'id_paciente' => $datos['id_paciente'],

            // Se actualiza la asignación del dentista según la cita.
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

        // Registrar notificación automática en la base de datos.
        $this->registrarNotificacionTratamiento(
            $tratamiento,
            'actualizado'
        );

        // Enviar SMS al paciente y a la doctora.
        $this->notificarTratamiento($tratamiento, 'actualizado');

        return response()->json([
            'message' => 'Tratamiento actualizado correctamente.',
            'tratamiento' => $tratamiento,
        ], 200);
    }

    /**
     * Registrar notificación automática de tratamiento.
     *
     * El mensaje completo se conserva en la base de datos.
     */
    private function registrarNotificacionTratamiento(
        Tratamiento $tratamiento,
        string $accion
    ): void {
        try {
            $tratamiento->loadMissing('paciente');

            $paciente = $tratamiento->paciente;

            if (!$paciente) {
                Log::warning(
                    'No se pudo registrar la notificación: paciente no encontrado.',
                    [
                        'id_tratamiento' => $tratamiento->id_tratamiento,
                    ]
                );

                return;
            }

            $nombrePaciente = trim(
                $paciente->nombre . ' ' . $paciente->apellidos
            );

            $nombreTratamiento = $tratamiento->nombre_tratamiento;

            $costo = number_format(
                (float) $tratamiento->costo_total,
                2
            );

            $titulo = $accion === 'registrado'
                ? 'Tratamiento registrado'
                : 'Tratamiento actualizado';

            $mensaje = $accion === 'registrado'
                ? "Dental Romo: Se registró el tratamiento {$nombreTratamiento} para {$nombrePaciente}. Costo total: \${$costo}. Fecha de inicio: {$tratamiento->fecha_inicio}."
                : "Dental Romo: Se actualizó el tratamiento {$nombreTratamiento} de {$nombrePaciente}. Costo total: \${$costo}. Fecha de inicio: {$tratamiento->fecha_inicio}.";

            DB::table('notificaciones')->insert([
                'id_tipo_notificacion' => 6,
                'id_paciente' => $tratamiento->id_paciente,
                'id_cita' => $tratamiento->id_cita,
                'id_pago' => null,
                'titulo' => $titulo,
                'mensaje' => $mensaje,
                'fecha_programada' => now(),
                'fecha_envio' => null,
                'leida' => false,
                'archivada' => false,
                'id_estatus' => 1,
                'destinatario_sms' => 'paciente',
            ]);

            Log::info(
                'Notificación automática de tratamiento registrada.',
                [
                    'id_tratamiento' => $tratamiento->id_tratamiento,
                    'id_paciente' => $tratamiento->id_paciente,
                    'accion' => $accion,
                ]
            );

        } catch (\Throwable $e) {
            Log::error(
                'Error al registrar notificación automática de tratamiento.',
                [
                    'id_tratamiento' => $tratamiento->id_tratamiento,
                    'error' => $e->getMessage(),
                ]
            );
        }
    }

    /**
     * Limitar un SMS a 160 caracteres.
     *
     * Si el mensaje supera el límite, se recorta
     * conservando espacio para puntos suspensivos.
     */
    private function limitarMensajeSms(string $mensaje): string
    {
        if (mb_strlen($mensaje, 'UTF-8') <= 160) {
            return $mensaje;
        }

        return mb_substr($mensaje, 0, 157, 'UTF-8') . '...';
    }

    /**
     * Enviar SMS al paciente y a la doctora
     * cuando se registra o actualiza un tratamiento.
     */
    private function notificarTratamiento(
        Tratamiento $tratamiento,
        string $accion
    ): void {
        try {
            $tratamiento->loadMissing('paciente');

            $paciente = $tratamiento->paciente;

            if (!$paciente) {
                Log::warning(
                    'No se pudo notificar el tratamiento: paciente no encontrado.',
                    [
                        'id_tratamiento' => $tratamiento->id_tratamiento,
                    ]
                );

                return;
            }

            $nombrePaciente = trim(
                $paciente->nombre . ' ' . $paciente->apellidos
            );

            $nombreTratamiento = $tratamiento->nombre_tratamiento;

            $costo = number_format(
                (float) $tratamiento->costo_total,
                2
            );

            /*
             * Mensajes SMS breves.
             * Se utilizan textos sin acentos.
             */
            $mensajePaciente = $accion === 'registrado'
                ? "Dental Romo: Hola {$nombrePaciente}, se registro tu tratamiento {$nombreTratamiento}. Costo: \${$costo}."
                : "Dental Romo: Hola {$nombrePaciente}, se actualizo tu tratamiento {$nombreTratamiento}. Costo: \${$costo}.";

            $mensajeDoctora = $accion === 'registrado'
                ? "Dental Romo: Tratamiento registrado: {$nombreTratamiento}. Paciente: {$nombrePaciente}. Costo: \${$costo}."
                : "Dental Romo: Tratamiento actualizado: {$nombreTratamiento}. Paciente: {$nombrePaciente}. Costo: \${$costo}.";

            // Aplicar límite de 160 caracteres.
            $mensajePaciente = $this->limitarMensajeSms(
                $mensajePaciente
            );

            $mensajeDoctora = $this->limitarMensajeSms(
                $mensajeDoctora
            );

            $sms = app(SmsMasivosService::class);

            $destinatarios = [
                'paciente' => [
                    'telefono' => $paciente->telefono,
                    'mensaje' => $mensajePaciente,
                ],
                'doctora' => [
                    'telefono' => config(
                        'services.smsmasivos.telefono_doctora'
                    ),
                    'mensaje' => $mensajeDoctora,
                ],
            ];

            foreach ($destinatarios as $tipo => $datos) {
                $telefono = $datos['telefono'];

                if (empty($telefono)) {
                    Log::warning(
                        'No se envio SMS de tratamiento: telefono no disponible.',
                        [
                            'id_tratamiento' => $tratamiento->id_tratamiento,
                            'destinatario' => $tipo,
                        ]
                    );

                    continue;
                }

                try {
                    $sms->enviar(
                        $telefono,
                        $datos['mensaje']
                    );

                    Log::info(
                        'SMS de tratamiento aceptado por el proveedor.',
                        [
                            'id_tratamiento' => $tratamiento->id_tratamiento,
                            'destinatario' => $tipo,
                            'accion' => $accion,
                            'caracteres' => mb_strlen(
                                $datos['mensaje'],
                                'UTF-8'
                            ),
                        ]
                    );

                } catch (\Throwable $e) {
                    Log::error(
                        'Error al enviar SMS de tratamiento.',
                        [
                            'id_tratamiento' => $tratamiento->id_tratamiento,
                            'destinatario' => $tipo,
                            'error' => $e->getMessage(),
                        ]
                    );
                }
            }

        } catch (\Throwable $e) {
            Log::error(
                'Error al preparar notificacion de tratamiento.',
                [
                    'id_tratamiento' => $tratamiento->id_tratamiento,
                    'error' => $e->getMessage(),
                ]
            );
        }
    }
}
