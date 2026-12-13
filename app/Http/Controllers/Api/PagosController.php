<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cita;
use App\Models\Estatus;
use App\Models\Paciente;
use App\Models\Pago;
use App\Models\TipoPago;
use App\Models\Tratamiento;
use App\Services\SmsMasivosService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PagosController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Consultar pagos
    |--------------------------------------------------------------------------
    */

    public function index()
    {
        $pagos = DB::table('pagos as p')
            ->leftJoin('pacientes as pa', 'pa.id_paciente', '=', 'p.id_paciente')
            ->leftJoin('tratamientos as tr', 'tr.id_tratamiento', '=', 'p.id_tratamiento')
            ->leftJoin('tipos_pago as tp', 'tp.id_tipo_pago', '=', 'p.id_tipo_pago')
            ->leftJoin('estatus as es', 'es.id_estatus', '=', 'p.id_estatus')
            ->select(
                'p.id_pago',
                'p.id_paciente',
                'p.id_tratamiento',
                'p.id_cita',
                'p.id_tipo_pago',
                'p.monto_abono',
                'p.concepto',
                'p.fecha_pago',
                'p.referencia',
                'p.id_estatus',
                'p.observaciones',
                'pa.nombre as paciente_nombre',
                'pa.apellidos as paciente_apellidos',
                'tr.nombre_tratamiento',
                'tr.costo_total',
                'tp.nombre as tipo_pago',
                'es.descripcion as estado'
            )
            ->orderByDesc('p.fecha_pago')
            ->orderByDesc('p.id_pago')
            ->get();

        return response()->json($pagos);
    }

    /*
    |--------------------------------------------------------------------------
    | Opciones para los formularios
    |--------------------------------------------------------------------------
    */

    public function opciones()
    {
        $pacientes = Paciente::query()
            ->orderBy('apellidos')
            ->orderBy('nombre')
            ->get([
                'id_paciente',
                'nombre',
                'apellidos',
                'id_estatus'
            ])
            ->map(fn ($p) => [
                'id' => $p->id_paciente,
                'id_paciente' => $p->id_paciente,
                'id_estatus' => $p->id_estatus,
                'label' => trim($p->nombre . ' ' . $p->apellidos),
            ]);

        $tratamientos = Tratamiento::with('paciente')
            ->orderByDesc('id_tratamiento')
            ->get()
            ->map(fn ($t) => [
                'id' => $t->id_tratamiento,
                'id_tratamiento' => $t->id_tratamiento,
                'id_paciente' => $t->id_paciente,
                'label' => ($t->nombre_tratamiento ?: 'Tratamiento')
                    . ' — ' . trim(
                        ($t->paciente->nombre ?? '') . ' ' .
                        ($t->paciente->apellidos ?? '')
                    ),
                'nombre_tratamiento' => $t->nombre_tratamiento,
                'costo_total' => $t->costo_total,
            ]);

        $citas = Cita::with('paciente')
            ->orderByDesc('fecha')
            ->orderByDesc('hora')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id_cita,
                'id_cita' => $c->id_cita,
                'id_paciente' => $c->id_paciente,
                'label' => trim(
                    ($c->paciente->nombre ?? '') . ' ' .
                    ($c->paciente->apellidos ?? '')
                ) . ' — ' . $c->fecha . ' ' .
                substr((string) $c->hora, 0, 5),
            ]);

        $tiposPago = TipoPago::query()
            ->orderBy('id_tipo_pago')
            ->get([
                'id_tipo_pago',
                'nombre'
            ])
            ->map(fn ($t) => [
                'id' => $t->id_tipo_pago,
                'nombre' => $t->nombre,
                'label' => $t->nombre,
            ]);

        $estatus = Estatus::query()
            ->orderBy('id_estatus')
            ->get([
                'id_estatus',
                'clave_estatus',
                'descripcion'
            ])
            ->map(fn ($e) => [
                'id' => $e->id_estatus,
                'id_estatus' => $e->id_estatus,
                'label' => $e->descripcion,
                'descripcion' => $e->descripcion,
            ]);

        return response()->json([
            'pacientes' => $pacientes,
            'tratamientos' => $tratamientos,
            'citas' => $citas,
            'tipos_pago' => $tiposPago,
            'estatus' => $estatus,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Registrar pago
    |--------------------------------------------------------------------------
    */

    public function store(Request $request)
    {
        $datos = $this->validarPago($request);

        /* Comprobar que el paciente seleccionado esté activo. */
        $paciente = Paciente::findOrFail($datos['id_paciente']);

        if ((int) $paciente->id_estatus !== 1) {
            throw ValidationException::withMessages([
                'id_paciente' => [
                    'No se puede registrar un pago para un paciente inactivo.',
                ],
            ]);
        }

        $this->validarRelaciones($datos);

        $pago = Pago::create([
            'id_paciente' => $datos['id_paciente'],
            'id_tratamiento' => $datos['id_tratamiento'] ?? null,
            'id_cita' => $datos['id_cita'] ?? null,
            'id_tipo_pago' => $datos['id_tipo_pago'],
            'monto_abono' => $datos['monto_abono'],
            'concepto' => $datos['concepto'],
            'fecha_pago' => $datos['fecha_pago'],
            'referencia' => $datos['referencia'] ?? null,
            'id_estatus' => $datos['id_estatus'],
            'observaciones' => $datos['observaciones'] ?? null,
        ]);

        // Notificar después de guardar correctamente el pago.
        $this->notificarPago($pago, 'registrado');

        return response()->json([
            'message' => 'Pago registrado correctamente.',
            'pago' => $pago,
        ], 201);
    }

    /*
    |--------------------------------------------------------------------------
    | Actualizar pago existente
    |--------------------------------------------------------------------------
    */

    public function update(Request $request, $id)
    {
        $pago = Pago::findOrFail($id);

        $datos = $this->validarPago($request);

        $this->validarRelaciones($datos);

        $actualizacion = [
            'id_paciente' => $datos['id_paciente'],
            'id_tratamiento' => $datos['id_tratamiento'] ?? null,
            'id_cita' => $datos['id_cita'] ?? null,
            'id_tipo_pago' => $datos['id_tipo_pago'],
            'monto_abono' => $datos['monto_abono'],
            'concepto' => $datos['concepto'],
            'fecha_pago' => $datos['fecha_pago'],
            'referencia' => $datos['referencia'] ?? null,
            'id_estatus' => $datos['id_estatus'],
            'observaciones' => $datos['observaciones'] ?? null,
        ];

        $camposNotificables = [
            'id_paciente',
            'id_tratamiento',
            'monto_abono',
            'concepto',
            'id_estatus',
        ];

        $pago->fill($actualizacion);

        $requiereNotificacion = $pago->isDirty(
            $camposNotificables
        );

        $pago->save();

        if ($requiereNotificacion) {
            $this->notificarPago($pago, 'actualizado');
        }

        return response()->json([
            'message' => 'Pago actualizado correctamente.',
            'pago' => $pago->fresh(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Notificar pago por SMS y registrar notificación
    |--------------------------------------------------------------------------
    */

    private function notificarPago(Pago $pago, string $accion)
    {
        try {

            $paciente = Paciente::find($pago->id_paciente);

            if (!$paciente) {
                Log::warning(
                    'No se encontró el paciente para notificar el pago.',
                    ['id_pago' => $pago->id_pago]
                );

                return;
            }

            $monto = number_format(
                (float) $pago->monto_abono,
                2,
                '.',
                ','
            );

            $nombrePaciente = trim(
                $paciente->nombre . ' ' . $paciente->apellidos
            );

            $saldo = null;

            // Calcular saldo si existe un tratamiento asociado.
            if ($pago->id_tratamiento) {

                $tratamiento = Tratamiento::find(
                    $pago->id_tratamiento
                );

                if ($tratamiento) {

                    $costoTotal = (float) $tratamiento->costo_total;

                    $totalAbonado = (float) Pago::where(
                        'id_tratamiento',
                        $pago->id_tratamiento
                    )
                        ->whereIn('id_estatus', [1, 3, 5])
                        ->sum('monto_abono');

                    $saldoPendiente = max(
                        0,
                        $costoTotal - $totalAbonado
                    );

                    $saldo = number_format(
                        $saldoPendiente,
                        2,
                        '.',
                        ','
                    );
                }
            }

            $accionTexto = $accion === 'registrado'
                ? 'registrado'
                : 'actualizado';

            /*
             * Mensaje breve para el paciente.
             */
            $mensajePaciente =
                "Dental Romo: Hola {$paciente->nombre}, tu pago de $" .
                $monto . " fue {$accionTexto}.";

            if ($pago->id_tratamiento && $saldo !== null) {

                if ((float) str_replace(',', '', $saldo) > 0) {
                    $mensajePaciente .= " Saldo: $" . $saldo . ".";
                } else {
                    $mensajePaciente .= " Tratamiento liquidado.";
                }
            }

            /*
             * Mensaje breve para la doctora.
             */
            $mensajeDoctora =
                "Dental Romo: Pago de $" . $monto .
                " {$accionTexto}. Paciente: {$nombrePaciente}.";

            if ($pago->id_tratamiento && $saldo !== null) {
                $mensajeDoctora .= " Saldo: $" . $saldo . ".";
            }

            /*
             * Registrar notificación automática.
             */
            $this->registrarNotificacionPago(
                $pago,
                $accion === 'registrado'
                    ? 'Pago registrado'
                    : 'Pago actualizado',
                $mensajePaciente
            );

            // Enviar SMS al paciente.
            $this->enviarSmsPago(
                $paciente->telefono,
                $mensajePaciente,
                'paciente',
                $pago->id_pago
            );

            // Enviar SMS a la doctora.
            $this->enviarSmsPago(
                config('services.smsmasivos.telefono_doctora'),
                $mensajeDoctora,
                'doctora',
                $pago->id_pago
            );

        } catch (\Throwable $e) {

            Log::error(
                'Error al preparar las notificaciones del pago.',
                [
                    'id_pago' => $pago->id_pago,
                    'error' => $e->getMessage()
                ]
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Registrar notificación automática de pago
    |--------------------------------------------------------------------------
    */

    private function registrarNotificacionPago(
        Pago $pago,
        string $titulo,
        string $mensaje
    ) {
        try {

            DB::table('notificaciones')->insert([
                'id_tipo_notificacion' => 5,
                'id_paciente' => $pago->id_paciente,
                'id_cita' => $pago->id_cita,
                'id_pago' => $pago->id_pago,
                'titulo' => $titulo,
                'mensaje' => $mensaje,
                'fecha_programada' => now(),
                'fecha_envio' => null,
                'leida' => false,
                'archivada' => false,
                'id_estatus' => 1,
                'destinatario_sms' => 'paciente',
            ]);

        } catch (\Throwable $e) {

            Log::error(
                'Error al registrar notificación automática de pago.',
                [
                    'id_pago' => $pago->id_pago,
                    'error' => $e->getMessage(),
                ]
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Enviar SMS individualmente
    |--------------------------------------------------------------------------
    */

    private function enviarSmsPago(
        ?string $telefono,
        string $mensaje,
        string $destinatario,
        int $idPago
    ) {
        if (empty($telefono)) {

            Log::warning(
                'No se pudo enviar el SMS del pago porque falta el teléfono.',
                [
                    'id_pago' => $idPago,
                    'destinatario' => $destinatario
                ]
            );

            return;
        }

        try {

            app(SmsMasivosService::class)->enviar(
                $telefono,
                $mensaje
            );

            Log::info(
                'SMS de pago aceptado por el proveedor.',
                [
                    'id_pago' => $idPago,
                    'destinatario' => $destinatario
                ]
            );

        } catch (\Throwable $e) {

            Log::error(
                'Error al enviar SMS de pago.',
                [
                    'id_pago' => $idPago,
                    'destinatario' => $destinatario,
                    'error' => $e->getMessage()
                ]
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Validaciones compartidas
    |--------------------------------------------------------------------------
    */

    private function validarPago(Request $request)
    {
        return $request->validate([

            'id_paciente' => [
                'required',
                'integer',
                'exists:pacientes,id_paciente'
            ],

            'id_tratamiento' => [
                'nullable',
                'integer',
                'exists:tratamientos,id_tratamiento'
            ],

            'id_cita' => [
                'nullable',
                'integer',
                'exists:citas,id_cita'
            ],

            'id_tipo_pago' => [
                'required',
                'integer',
                'exists:tipos_pago,id_tipo_pago'
            ],

            'monto_abono' => [
                'required',
                'numeric',
                'gt:0'
            ],

            'concepto' => [
                'required',
                'string',
                'max:255'
            ],

            'fecha_pago' => [
                'required',
                'date'
            ],

            'referencia' => [
                'nullable',
                'string',
                'max:255'
            ],

            'id_estatus' => [
                'required',
                'integer',
                'exists:estatus,id_estatus'
            ],

            'observaciones' => [
                'nullable',
                'string'
            ],
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Validar que las relaciones pertenezcan al paciente
    |--------------------------------------------------------------------------
    */

    private function validarRelaciones(array $datos)
    {
        if (!empty($datos['id_tratamiento'])) {

            $tratamiento = Tratamiento::findOrFail(
                $datos['id_tratamiento']
            );

            if (
                (int) $tratamiento->id_paciente !==
                (int) $datos['id_paciente']
            ) {
                throw ValidationException::withMessages([
                    'id_tratamiento' => [
                        'El tratamiento no pertenece al paciente seleccionado.'
                    ],
                ]);
            }
        }

        if (!empty($datos['id_cita'])) {

            $cita = Cita::findOrFail(
                $datos['id_cita']
            );

            if (
                (int) $cita->id_paciente !==
                (int) $datos['id_paciente']
            ) {
                throw ValidationException::withMessages([
                    'id_cita' => [
                        'La cita no pertenece al paciente seleccionado.'
                    ],
                ]);
            }
        }
    }
}
