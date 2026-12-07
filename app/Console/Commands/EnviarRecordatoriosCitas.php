<?php

namespace App\Console\Commands;

use App\Models\Cita;
use App\Services\SmsMasivosService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;

class EnviarRecordatoriosCitas extends Command
{
    protected $signature = 'citas:enviar-recordatorios';

    protected $description = 'Envía recordatorios SMS de citas 24 y 2 horas antes';

    public function handle(SmsMasivosService $sms): int
    {
        $ahora = now();

        $this->info('Revisando citas para enviar recordatorios...');

        $citas = Cita::with('paciente')
            ->where('id_estatus', 1)
            ->whereNotNull('fecha')
            ->whereNotNull('hora')
            ->get();

        foreach ($citas as $cita) {

            if (!$cita->paciente) {
                continue;
            }

            try {
                $fechaHoraCita = Carbon::parse(
                    $cita->fecha . ' ' . $cita->hora,
                    config('app.timezone')
                );

                /*
                 * No procesar citas que ya pasaron.
                 */
                if ($fechaHoraCita->lessThanOrEqualTo($ahora)) {
                    continue;
                }

                $recordatorios = [
                    24 => 1440,
                    2 => 120,
                ];

                foreach ($recordatorios as $horas => $minutosObjetivo) {

                    $fechaProgramada = $fechaHoraCita->copy()
                        ->subMinutes($minutosObjetivo);

                    /*
                     * Ventana de tolerancia de cinco minutos.
                     * Permite recuperar una ejecución ligeramente retrasada.
                     */
                    if (
                        $ahora->lessThan($fechaProgramada) ||
                        $ahora->greaterThanOrEqualTo(
                            $fechaProgramada->copy()->addMinutes(5)
                        )
                    ) {
                        continue;
                    }

                    $nombrePaciente = trim(
                        $cita->paciente->nombre . ' ' .
                        $cita->paciente->apellidos
                    );

                    $titulo = "Recordatorio {$horas} horas";

                    /*
                     * Mensaje para el paciente.
                     */
                    $mensajePaciente = $horas === 24
                        ? "Dental Romo: Hola {$cita->paciente->nombre}, te recordamos que mañana tienes una cita a las {$cita->hora}. ¡Te esperamos!"
                        : "Dental Romo: Hola {$cita->paciente->nombre}, te recordamos que tu cita es en 2 horas. ¡Te esperamos!";

                    /*
                     * Mensaje para la doctora.
                     */
                    $mensajeDoctora = "Dental Romo: Recordatorio de cita en {$horas} horas. Paciente: {$nombrePaciente}. Fecha: {$cita->fecha}. Hora: {$cita->hora}.";

                    /*
                     * Limitar los mensajes a 160 caracteres.
                     */
                    $mensajePaciente = $this->limitarMensajeSms(
                        $mensajePaciente
                    );

                    $mensajeDoctora = $this->limitarMensajeSms(
                        $mensajeDoctora
                    );

                    /*
                     * Procesar cada destinatario por separado.
                     */
                    $destinatarios = [
                        'paciente' => [
                            'telefono' => $cita->paciente->telefono,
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
                                'No se encontró teléfono para recordatorio SMS.',
                                [
                                    'id_cita' => $cita->id_cita,
                                    'destinatario' => $tipo,
                                ]
                            );

                            continue;
                        }

                        /*
                         * Reservar el registro antes de enviar.
                         * El índice único evita reservas duplicadas.
                         */
                        $reservado = DB::table('notificaciones')
                            ->insertOrIgnore([
                                'id_tipo_notificacion' => 1,
                                'id_paciente' => $cita->id_paciente,
                                'id_cita' => $cita->id_cita,
                                'id_pago' => null,
                                'titulo' => $titulo,
                                'mensaje' => $datos['mensaje'],
                                'fecha_programada' => $fechaProgramada,
                                'fecha_envio' => null,
                                'destinatario_sms' => $tipo,
                                'leida' => false,
                                'id_estatus' => 1,
                            ]);

                        if ($reservado === 0) {
                            $this->line(
                                "Ya existe el recordatorio para {$tipo}, cita {$cita->id_cita}."
                            );

                            continue;
                        }

                        try {
                            /*
                             * Enviar SMS individual.
                             */
                            $sms->enviar(
                                $telefono,
                                $datos['mensaje']
                            );

                            /*
                             * Marcar la fecha cuando la API acepta
                             * correctamente la solicitud.
                             */
                            DB::table('notificaciones')
                                ->where('id_cita', $cita->id_cita)
                                ->where('id_tipo_notificacion', 1)
                                ->where('titulo', $titulo)
                                ->where('destinatario_sms', $tipo)
                                ->whereNull('fecha_envio')
                                ->update([
                                    'fecha_envio' => now(),
                                ]);

                            $this->info(
                                "Recordatorio de {$horas} horas procesado para {$tipo}, cita {$cita->id_cita}."
                            );

                        } catch (\Throwable $e) {

                            /*
                             * Si falla el envío, eliminar la reserva
                             * para permitir un nuevo intento.
                             */
                            DB::table('notificaciones')
                                ->where('id_cita', $cita->id_cita)
                                ->where('id_tipo_notificacion', 1)
                                ->where('titulo', $titulo)
                                ->where('destinatario_sms', $tipo)
                                ->whereNull('fecha_envio')
                                ->delete();

                            Log::error(
                                'Error al enviar recordatorio SMS.',
                                [
                                    'id_cita' => $cita->id_cita,
                                    'destinatario' => $tipo,
                                    'error' => $e->getMessage(),
                                ]
                            );

                            $this->error(
                                "No se pudo enviar el SMS a {$tipo}."
                            );
                        }
                    }
                }

            } catch (\Throwable $e) {

                Log::error(
                    'Error procesando recordatorio de cita.',
                    [
                        'id_cita' => $cita->id_cita,
                        'error' => $e->getMessage(),
                    ]
                );
            }
        }

        $this->info('Revisión de recordatorios finalizada.');

        return self::SUCCESS;
    }

    /*
     * Evita que un mensaje SMS supere los 160 caracteres.
     */
    private function limitarMensajeSms(string $mensaje): string
    {
        if (mb_strlen($mensaje, 'UTF-8') <= 160) {
            return $mensaje;
        }

        return mb_substr($mensaje, 0, 157, 'UTF-8') . '...';
    }
}
