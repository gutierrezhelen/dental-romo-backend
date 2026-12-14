<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Acceso;
use App\Models\Cita;
use App\Models\Expediente;
use App\Models\Mcd;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\SmsMasivosService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class ClienteController extends Controller
{
    /**
     * Registro de un nuevo paciente.
     */
    public function registro(Request $request)
    {
        $request->validate([
            'nombre'           => 'required|string|max:100',
            'apellidos'        => 'required|string|max:100',
            'telefono'         => 'required|string|max:15',
            'correo'           => 'required|email|max:150',
            'fecha_nacimiento' => 'required|date',
            'sexo'             => 'required|string|max:15',
            'direccion'        => 'nullable|string|max:255',
            'nombre_usuario'   => 'required|string|unique:acceso,nombre_usuario',
            'contrasena'       => 'required|string|min:6',
        ]);

        DB::beginTransaction();

        try {
            $acceso = Acceso::create([
                'nombre_usuario'  => $request->nombre_usuario,
                'contrasena'      => Hash::make($request->contrasena),
                'id_tipo_usuario' => 3,
                'id_estatus'      => 1,
            ]);

            Usuario::create([
                'nombre'         => $request->nombre,
                'apellidos'      => $request->apellidos,
                'telefono'       => $request->telefono,
                'correo'         => $request->correo,
                'fecha_registro' => now(),
                'id_rol'         => 3,
                'id_acceso'      => $acceso->id_acceso,
                'id_estatus'     => 1,
            ]);

            $paciente = Paciente::create([
                'nombre'           => $request->nombre,
                'apellidos'        => $request->apellidos,
                'fecha_nacimiento' => $request->fecha_nacimiento,
                'sexo'             => $request->sexo,
                'telefono'         => $request->telefono,
                'direccion'        => $request->direccion ?? 'Frontera Comalapa',
                'correo'           => $request->correo,
                'fecha_registro'   => now(),
                'id_estatus'       => 1,
            ]);

            Expediente::create([
                'id_paciente'             => $paciente->id_paciente,
                'fecha_apertura'          => now(),
                'observaciones_generales' => 'Expediente inicial generado al registrarse.',
                'id_estatus'              => 1,
            ]);

            DB::commit();

            return response()->json([
                'message'  => 'Paciente registrado exitosamente.',
                'paciente' => $paciente,
            ], 201);

        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Error al registrar paciente.', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Error al guardar el paciente.',
            ], 500);
        }
    }

    /**
     * Obtener el paciente relacionado con el usuario autenticado.
     */
    private function obtenerPaciente($acceso)
    {
        if (!$acceso) {
            return null;
        }

        $usuario = Usuario::where(
            'id_acceso',
            $acceso->id_acceso
        )->first();

        if (!$usuario) {
            return null;
        }

        $correo = trim((string) $usuario->correo);
        $telefono = trim((string) $usuario->telefono);

        if ($correo !== '') {
            $paciente = Paciente::whereRaw(
                'LOWER(TRIM(correo)) = LOWER(?)',
                [$correo]
            )->first();

            if ($paciente) {
                return $paciente;
            }
        }

        if ($telefono !== '') {
            $paciente = Paciente::where(
                'telefono',
                $telefono
            )->first();

            if ($paciente) {
                return $paciente;
            }
        }

        return null;
    }

    /**
     * Registrar notificación interna de una nueva cita.
     */
    private function registrarNotificacionCita(
        Cita $cita,
        Paciente $paciente,
        string $motivo
    ) {
        try {
            $nombrePaciente = trim(
                $paciente->nombre . ' ' . $paciente->apellidos
            );

            DB::table('notificaciones')->insert([
                'id_tipo_notificacion' => 7,
                'id_paciente'          => $cita->id_paciente,
                'id_cita'              => $cita->id_cita,
                'id_pago'              => null,

                'titulo' => 'Nueva cita registrada',

                'mensaje' => "El paciente {$nombrePaciente} ha solicitado una cita para el {$cita->fecha} a las {$cita->hora}. Motivo: {$motivo}.",

                'fecha_programada' => now(),
                'fecha_envio'      => null,

                'leida'     => false,
                'archivada' => false,

                'id_estatus' => 1,

                'destinatario_sms' => null,
            ]);

        } catch (\Throwable $e) {
            Log::error(
                'Error al registrar notificación de nueva cita.',
                [
                    'id_cita' => $cita->id_cita,
                    'error'   => $e->getMessage(),
                ]
            );
        }
    }

    /**
     * Solicitar una nueva cita.
     *
     * Las citas comienzan en estado Pendiente (3).
     */
    public function agendarCita(Request $request)
    {
        /*
         * Validar los datos recibidos.
         */
        $datos = $request->validate([
            'fecha' => 'required|date|date_format:Y-m-d',
            'hora'  => 'required|date_format:H:i',
            'motivo' => 'required|string|max:255',
        ]);

        /*
         * Obtener el paciente autenticado.
         */
        $paciente = $this->obtenerPaciente(
            $request->user()
        );

        if (!$paciente) {
            return response()->json([
                'message' => 'No se encontró el perfil del paciente.',
            ], 404);
        }

        /*
         * Buscar un dentista activo.
         *
         * No se utiliza un identificador fijo enviado
         * desde el frontend.
         */
        $dentista = Mcd::where('id_estatus', 1)
            ->orderBy('id_dentista')
            ->first();

        if (!$dentista) {
            return response()->json([
                'message' => 'No se encontró un dentista disponible para asignar la cita.',
            ], 422);
        }

        try {

            /*
             * Guardar la cita en la base de datos.
             *
             * Se realiza antes de los SMS para que
             * un problema de mensajería no afecte
             * el registro de la solicitud.
             */
            $cita = DB::transaction(function () use (
                $paciente,
                $dentista,
                $datos
            ) {
                return Cita::create([
                    'id_paciente' => $paciente->id_paciente,
                    'id_dentista' => $dentista->id_dentista,
                    'fecha'       => $datos['fecha'],
                    'hora'        => $datos['hora'],
                    'motivo'      => trim($datos['motivo']),
                    'id_estatus'  => 3,
                ]);
            });

        } catch (\Throwable $e) {

            Log::error('Error al guardar una nueva cita.', [
                'id_paciente' => $paciente->id_paciente,
                'id_dentista' => $dentista->id_dentista,
                'fecha'       => $datos['fecha'],
                'hora'        => $datos['hora'],
                'error'       => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'No fue posible registrar la cita. Verifica los datos e inténtalo nuevamente.',
            ], 500);
        }

        /*
         * Registrar la notificación interna.
         * Esta función maneja sus propios errores.
         */
        $this->registrarNotificacionCita(
            $cita,
            $paciente,
            $datos['motivo']
        );

        /*
         * Preparar los mensajes SMS.
         */
        $nombrePaciente = trim(
            $paciente->nombre . ' ' . $paciente->apellidos
        );

        $fechaCita = $datos['fecha'];
        $horaCita = $datos['hora'];

        $mensajePaciente = "Dental Romo: Hola {$paciente->nombre}, recibimos tu solicitud de cita para el {$fechaCita} a las {$horaCita}. Tu cita está pendiente de confirmación.";

        $mensajeDoctora = "Dental Romo: Nueva solicitud de cita. Paciente: {$nombrePaciente}. Fecha: {$fechaCita}. Hora: {$horaCita}. Motivo: {$datos['motivo']}.";

        /*
         * Enviar SMS sin afectar el registro de la cita.
         */
        try {

            app(SmsMasivosService::class)->notificarCita(
                $paciente->telefono,
                $mensajePaciente,
                $mensajeDoctora
            );

        } catch (\Throwable $e) {

            Log::error('La cita se registró, pero falló el envío de SMS.', [
                'id_cita'     => $cita->id_cita,
                'id_paciente' => $paciente->id_paciente,
                'error'       => $e->getMessage(),
            ]);
        }

        /*
         * Cargar el estado de la cita.
         */
        $cita->load('estatus');

        /*
         * Responder que la solicitud fue registrada.
         */
        return response()->json([
            'message' => 'Solicitud de cita registrada correctamente.',
            'cita'    => $cita,
        ], 201);
    }

    /**
     * Perfil del paciente autenticado.
     */
    public function miPerfil(Request $request)
    {
        $acceso = $request->user();

        $usuario = Usuario::where(
            'id_acceso',
            $acceso->id_acceso
        )->first();

        if (!$usuario) {
            return response()->json([
                'message' => 'Usuario no encontrado.',
            ], 404);
        }

        $paciente = $this->obtenerPaciente($acceso);

        return response()->json([
            'usuario'  => $usuario,
            'paciente' => $paciente,
        ], 200);
    }

    /**
     * Todas las citas del paciente autenticado.
     */
    public function misCitas(Request $request)
    {
        $paciente = $this->obtenerPaciente(
            $request->user()
        );

        if (!$paciente) {
            return response()->json([
                'paciente'         => null,
                'citas'            => [],
                'citas_pendientes' => [],
            ], 200);
        }

        $citas = Cita::with('estatus')
            ->where(
                'id_paciente',
                $paciente->id_paciente
            )
            ->orderBy('fecha', 'asc')
            ->orderBy('hora', 'asc')
            ->get();

        return response()->json([
            'paciente' => $paciente,
            'citas'    => $citas,

            'citas_pendientes' => $citas
                ->whereIn('id_estatus', [1, 3])
                ->values(),
        ], 200);
    }

    /**
     * Historial de consultas atendidas.
     */
    public function historialConsultas(Request $request)
    {
        $paciente = $this->obtenerPaciente(
            $request->user()
        );

        if (!$paciente) {
            return response()->json([
                'consultas_pasadas' => [],
            ], 200);
        }

        $consultas = Cita::with('estatus')
            ->where(
                'id_paciente',
                $paciente->id_paciente
            )
            ->where('id_estatus', 5)
            ->select([
                'id_cita',
                'id_paciente',
                'id_estatus',
                'fecha',
                'hora',
                'motivo',
            ])
            ->orderBy('fecha', 'desc')
            ->orderBy('hora', 'desc')
            ->get();

        return response()->json([
            'consultas_pasadas' => $consultas,
        ], 200);
    }
}
