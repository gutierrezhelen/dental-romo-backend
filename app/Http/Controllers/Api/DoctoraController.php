<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cita;
use App\Models\Paciente;
use App\Services\SmsMasivosService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class DoctoraController extends Controller
{
    /**
     * GET /api/doctora/citas
     * Lista las citas junto con el paciente, dentista y su estado.
     */
    public function listarCitas()
    {
        $citas = Cita::with([
            'paciente',
            'estatus',
            'dentista.usuario'
        ])
            ->orderBy('fecha', 'desc')
            ->orderBy('hora', 'asc')
            ->get();

        return response()->json($citas, 200);
    }

    /**
     * GET /api/doctora/pacientes
     * Lista los pacientes con su estado para los selectores de React.
     */
    public function listarPacientes()
    {
        $pacientes = Paciente::all()->map(function ($paciente) {
            return [
                'id' => $paciente->id_paciente,
                'id_paciente' => $paciente->id_paciente,
                'nombre' => $paciente->nombre,
                'apellidos' => $paciente->apellidos,
                'id_estatus' => $paciente->id_estatus,
                'label' => trim(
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
     * GET /api/doctora/citas/dentistas
     * Lista los dentistas activos para asignarlos a las citas.
     */
    public function listarDentistasActivos()
    {
        $dentistas = DB::table('dentistas as d')
            ->join('usuarios as u', 'u.id_usuario', '=', 'd.id_usuario')
            ->where('d.id_estatus', 1)
            ->orderBy('u.nombre')
            ->get([
                'd.id_dentista',
                'u.nombre',
                'u.apellidos',
                'd.especialidad',
            ]);

        return response()->json($dentistas, 200);
    }

    /**
     * Comprueba si una cita se cruza con otra cita
     * pendiente o confirmada del mismo dentista.
     *
     * Considera la duración de ambas citas.
     * También contempla citas que terminan al día siguiente.
     * Al reprogramar, excluye la propia cita.
     */
    private function existeConflictoHorario(
        $fecha,
        $hora,
        $duracionMinutos,
        $idDentista,
        $idCitaExcluir = null
    ) {
        $inicioNueva = Carbon::parse($fecha . ' ' . $hora);

        $finNueva = $inicioNueva->copy()->addMinutes(
            $duracionMinutos
        );

        $fechaBusquedaDesde = $inicioNueva
            ->copy()
            ->subMinutes(480)
            ->toDateString();

        $fechaBusquedaHasta = $finNueva->toDateString();

        $consulta = Cita::query()
            ->where('id_dentista', $idDentista)
            ->whereIn('id_estatus', [1, 3])
            ->whereDate('fecha', '>=', $fechaBusquedaDesde)
            ->whereDate('fecha', '<=', $fechaBusquedaHasta);

        if ($idCitaExcluir !== null) {
            $consulta->where('id_cita', '!=', $idCitaExcluir);
        }

        $citasExistentes = $consulta->get();

        foreach ($citasExistentes as $citaExistente) {
            $duracionExistente = (int) (
                $citaExistente->duracion_minutos ?? 60
            );

            $inicioExistente = Carbon::parse(
                $citaExistente->fecha . ' ' . $citaExistente->hora
            );

            $finExistente = $inicioExistente->copy()
                ->addMinutes($duracionExistente);

            if (
                $inicioNueva->lt($finExistente) &&
                $finNueva->gt($inicioExistente)
            ) {
                return true;
            }
        }

        return false;
    }

    /*
    |--------------------------------------------------------------------------
    | REGISTRAR NOTIFICACIÓN AUTOMÁTICA DE CITA
    |--------------------------------------------------------------------------
    */

    /**
     * Registra una notificación interna para la campanita.
     *
     * Tipos:
     * 2 = Confirmación de cita.
     * 3 = Cancelación de cita.
     * 4 = Reprogramación de cita.
     * 7 = Nueva cita registrada.
     */
    private function registrarNotificacionCita(
        $cita,
        $tipo,
        $titulo,
        $mensaje
    ) {
        try {
            DB::table('notificaciones')->insert([
                'id_tipo_notificacion' => $tipo,
                'id_paciente' => $cita->id_paciente,
                'id_cita' => $cita->id_cita,
                'id_pago' => null,
                'titulo' => $titulo,
                'mensaje' => $mensaje,
                'fecha_programada' => now(),
                'fecha_envio' => null,
                'leida' => false,
                'archivada' => false,
                'id_estatus' => 1,
                'destinatario_sms' => null,
            ]);

        } catch (\Throwable $e) {
            Log::error(
                'Error al registrar notificación automática de cita.',
                [
                    'id_cita' => $cita->id_cita ?? null,
                    'tipo' => $tipo,
                    'error' => $e->getMessage(),
                ]
            );
        }
    }

    /**
     * Elimina notificaciones anteriores relacionadas con una cita.
     *
     * No elimina avisos de pagos ni de tratamientos.
     */
    private function eliminarNotificacionesAnterioresCita($cita)
    {
        try {
            DB::table('notificaciones')
                ->where('id_cita', $cita->id_cita)
                ->whereIn('id_tipo_notificacion', [1, 2, 3, 4, 7])
                ->delete();

        } catch (\Throwable $e) {
            Log::error(
                'Error al eliminar notificaciones anteriores de la cita.',
                [
                    'id_cita' => $cita->id_cita ?? null,
                    'error' => $e->getMessage(),
                ]
            );
        }
    }

    /**
     * POST /api/doctora/citas
     * Registra una nueva cita con estado Pendiente.
     */
    public function crearCita(Request $request)
    {
        $datos = $request->validate([
            'id_paciente' => [
                'required',
                'integer',
                Rule::exists('pacientes', 'id_paciente')
                    ->where('id_estatus', 1),
            ],

            // Se conserva el dentista predeterminado 1.
            // Si React envía otro dentista, debe existir y estar activo.
            'id_dentista' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('dentistas', 'id_dentista')
                    ->where('id_estatus', 1),
            ],

            'fecha' => [
                'required',
                'date',
            ],

            'hora' => [
                'required',
                'date_format:H:i',
            ],

            'duracion_minutos' => [
                'sometimes',
                'nullable',
                'integer',
                'min:5',
                'max:480',
            ],

            'motivo' => [
                'required',
                'string',
            ],

            'observaciones' => [
                'nullable',
                'string',
            ],
        ], [
            'id_paciente.exists' =>
                'No se puede registrar una cita para un paciente inactivo o inexistente.',

            'id_dentista.exists' =>
                'El dentista seleccionado está inactivo o no existe.',
        ]);

        $idDentista = $datos['id_dentista'] ?? 1;

        // Comprobar que el dentista predeterminado también esté activo.
        if (!isset($datos['id_dentista'])) {
            $dentistaActivo = DB::table('dentistas')
                ->where('id_dentista', $idDentista)
                ->where('id_estatus', 1)
                ->exists();

            if (!$dentistaActivo) {
                return response()->json([
                    'message' => 'El dentista predeterminado no existe o está inactivo. Selecciona un dentista activo.',
                ], 422);
            }
        }

        /*
         * Si no se recibe duración, se asignan 60 minutos.
         */
        $duracionMinutos = (int) (
            $datos['duracion_minutos'] ?? 60
        );

        /*
         * Verificar disponibilidad considerando
         * la duración completa de la cita.
         */
        $hayConflicto = $this->existeConflictoHorario(
            $datos['fecha'],
            $datos['hora'],
            $duracionMinutos,
            $idDentista
        );

        if ($hayConflicto) {
            return response()->json([
                'message' => 'El dentista ya tiene otra cita pendiente o confirmada que se cruza con ese horario. Selecciona otro horario.',
            ], 409);
        }

        /*
         * Registrar cita.
         */
        $cita = Cita::create([
            'id_paciente' => $datos['id_paciente'],
            'id_dentista' => $idDentista,
            'fecha' => $datos['fecha'],
            'hora' => $datos['hora'],
            'duracion_minutos' => $duracionMinutos,
            'motivo' => $datos['motivo'],
            'observaciones' => $datos['observaciones'] ?? null,
            'id_estatus' => 3,
        ]);

        $cita->load([
            'paciente',
            'estatus',
            'dentista.usuario'
        ]);

        $nombrePaciente = trim(
            $cita->paciente->nombre . ' ' .
            $cita->paciente->apellidos
        );

        $fechaCita = $cita->fecha;
        $horaCita = $cita->hora;

        /*
         * Mensajes SMS.
         */
        $mensajePaciente = "Dental Romo: Hola {$cita->paciente->nombre}, tu cita ha sido registrada para el {$fechaCita} a las {$horaCita}. Duracion estimada: {$duracionMinutos} minutos. Esta pendiente de confirmacion.";

        $mensajeDoctora = "Dental Romo: Nueva cita registrada. Paciente: {$nombrePaciente}. Fecha: {$fechaCita}. Hora: {$horaCita}. Duracion: {$duracionMinutos} minutos. Motivo: {$cita->motivo}.";

        /*
         * Se conserva el envío SMS existente.
         */
        app(SmsMasivosService::class)->notificarCita(
            $cita->paciente->telefono,
            $mensajePaciente,
            $mensajeDoctora
        );

        /*
         * Tipo 7: Nueva cita registrada.
         */
        $this->registrarNotificacionCita(
            $cita,
            7,
            'Nueva cita registrada',
            $mensajePaciente
        );

        return response()->json([
            'message' => 'Cita agendada correctamente.',
            'cita' => $cita,
        ], 201);
    }

    /**
     * PUT /api/doctora/citas/{id}
     *
     * Permite:
     * - Confirmar una cita.
     * - Cancelar una cita pendiente o confirmada.
     * - Finalizar una cita.
     * - Reprogramar una cita conservando su duración.
     */
    public function actualizarCita(Request $request, $id)
    {
        $cita = Cita::with('paciente')->findOrFail($id);

        $estadoActual = (int) $cita->id_estatus;

        /*
         * Detectar si la solicitud contiene una reprogramación.
         */
        $esReprogramacion =
            $request->exists('fecha') ||
            $request->exists('hora');

        /*
        |--------------------------------------------------------------------------
        | REPROGRAMACIÓN DE UNA CITA
        |--------------------------------------------------------------------------
        */

        if ($esReprogramacion) {
            $datos = $request->validate([
                'fecha' => [
                    'required',
                    'date',
                ],

                'hora' => [
                    'required',
                    'date_format:H:i',
                ],
            ]);

            if (!in_array($estadoActual, [1, 3], true)) {
                return response()->json([
                    'message' => 'Solo se pueden reprogramar citas pendientes o confirmadas.',
                ], 422);
            }

            $fechaAnterior = substr(
                (string) $cita->fecha,
                0,
                10
            );

            $horaAnterior = substr(
                (string) $cita->hora,
                0,
                5
            );

            $fechaNueva = $datos['fecha'];
            $horaNueva = $datos['hora'];

            /*
             * Conservar duración original.
             */
            $duracionMinutos = (int) (
                $cita->duracion_minutos ?? 60
            );

            /*
             * Evitar notificaciones si no cambió
             * la fecha ni la hora.
             */
            $cambioFechaHora =
                $fechaAnterior !== $fechaNueva ||
                $horaAnterior !== $horaNueva;

            if (!$cambioFechaHora) {
                return response()->json([
                    'message' => 'La fecha y hora son iguales a las actuales.',
                    'cita' => $cita->load([
                        'paciente',
                        'estatus',
                        'dentista.usuario'
                    ]),
                ], 200);
            }

            /*
             * Comprobar traslapes con las demás citas.
             * Se excluye la cita que estamos reprogramando.
             */
            $hayConflicto = $this->existeConflictoHorario(
                $fechaNueva,
                $horaNueva,
                $duracionMinutos,
                $cita->id_dentista,
                $cita->id_cita
            );

            if ($hayConflicto) {
                return response()->json([
                    'message' => 'No es posible reprogramar la cita. El horario se cruza con otra cita pendiente o confirmada del mismo dentista. Selecciona otro horario.',
                ], 409);
            }

            /*
             * Actualizar fecha y hora.
             * La duración y el estado se conservan.
             */
            $cita->fecha = $fechaNueva;
            $cita->hora = $horaNueva;
            $cita->save();

            $cita->load([
                'paciente',
                'estatus',
                'dentista.usuario'
            ]);

            $nombrePaciente = trim(
                $cita->paciente->nombre . ' ' .
                $cita->paciente->apellidos
            );

            /*
             * Mensajes SMS.
             */
            $mensajePaciente = "Dental Romo: Hola {$cita->paciente->nombre}, tu cita ha sido reprogramada. Nueva fecha: {$cita->fecha}. Nueva hora: {$cita->hora}. Duracion estimada: {$duracionMinutos} minutos. Si tienes dudas, comunicate con la clinica.";

            $mensajeDoctora = "Dental Romo: La cita de {$nombrePaciente} ha sido reprogramada. Nueva fecha: {$cita->fecha}. Nueva hora: {$cita->hora}. Duracion: {$duracionMinutos} minutos.";

            /*
             * Se conserva el envío SMS existente.
             */
            app(SmsMasivosService::class)->notificarCita(
                $cita->paciente->telefono,
                $mensajePaciente,
                $mensajeDoctora
            );

            /*
             * Eliminar notificaciones anteriores de esta cita.
             */
            $this->eliminarNotificacionesAnterioresCita($cita);

            /*
             * Tipo 4: Reprogramación de cita.
             */
            $this->registrarNotificacionCita(
                $cita,
                4,
                'Cita reprogramada',
                $mensajePaciente
            );

            return response()->json([
                'message' => 'Cita reprogramada correctamente.',
                'cita' => $cita,
            ], 200);
        }

        /*
        |--------------------------------------------------------------------------
        | ACTUALIZACIÓN NORMAL DEL ESTADO DE LA CITA
        |--------------------------------------------------------------------------
        */

        $datos = $request->validate([
            'id_estatus' => 'required|integer|in:1,3,4,5',
        ]);

        $nuevoEstado = (int) $datos['id_estatus'];

        /*
         * Transiciones permitidas:
         * 3 = Pendiente.
         * 1 = Confirmada.
         * 4 = Cancelada.
         * 5 = Finalizada.
         */
        $transicionesPermitidas = [
            3 => [1, 4],
            1 => [4, 5],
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

        $cita->load([
            'paciente',
            'estatus',
            'dentista.usuario'
        ]);

        /*
        |--------------------------------------------------------------------------
        | CONFIRMAR CITA
        |--------------------------------------------------------------------------
        */

        if ($estadoActual === 3 && $nuevoEstado === 1) {
            $mensajePaciente = "Dental Romo: Hola {$cita->paciente->nombre}, tu cita del {$cita->fecha} a las {$cita->hora} ha sido confirmada. Te esperamos.";

            $mensajeDoctora = "Dental Romo: Se ha confirmado la cita de {$cita->paciente->nombre} {$cita->paciente->apellidos} para el {$cita->fecha} a las {$cita->hora}.";

            /*
             * Se conserva el envío SMS existente.
             */
            app(SmsMasivosService::class)->notificarCita(
                $cita->paciente->telefono,
                $mensajePaciente,
                $mensajeDoctora
            );

            /*
             * Eliminar notificaciones anteriores de esta cita.
             */
            $this->eliminarNotificacionesAnterioresCita($cita);

            /*
             * Tipo 2: Confirmación de cita.
             */
            $this->registrarNotificacionCita(
                $cita,
                2,
                'Cita confirmada',
                $mensajePaciente
            );
        }

        /*
        |--------------------------------------------------------------------------
        | CANCELAR CITA
        |--------------------------------------------------------------------------
        */

        if (
            in_array($estadoActual, [1, 3], true) &&
            $nuevoEstado === 4
        ) {
            $mensajePaciente = "Dental Romo: Hola {$cita->paciente->nombre}, tu cita programada para el {$cita->fecha} a las {$cita->hora} ha sido cancelada. Comunicate con la clinica si necesitas agendar otra.";

            $mensajeDoctora = "Dental Romo: Se ha cancelado la cita de {$cita->paciente->nombre} {$cita->paciente->apellidos}, programada para el {$cita->fecha} a las {$cita->hora}.";

            /*
             * Se conserva el envío SMS existente.
             */
            app(SmsMasivosService::class)->notificarCita(
                $cita->paciente->telefono,
                $mensajePaciente,
                $mensajeDoctora
            );

            /*
             * Eliminar notificaciones anteriores de esta cita.
             */
            $this->eliminarNotificacionesAnterioresCita($cita);

            /*
             * Tipo 3: Cancelación de cita.
             */
            $this->registrarNotificacionCita(
                $cita,
                3,
                'Cita cancelada',
                $mensajePaciente
            );
        }

        return response()->json([
            'message' => 'Estado de la cita actualizado correctamente.',
            'cita' => $cita,
        ], 200);
    }
}
