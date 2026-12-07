<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class NotificacionesController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | LISTAR NOTIFICACIONES
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        try {

            // Por defecto se consultan las notificaciones activas.
            // Si archivadas=true, se consultan las archivadas.
            $archivadas = $request->boolean('archivadas', false);

            $notificaciones = DB::table('notificaciones as n')
                ->join(
                    'tipo_notificaciones as tn',
                    'n.id_tipo_notificacion',
                    '=',
                    'tn.id_tipo_notificacion'
                )
                ->join(
                    'pacientes as p',
                    'n.id_paciente',
                    '=',
                    'p.id_paciente'
                )
                ->join(
                    'estatus as e',
                    'n.id_estatus',
                    '=',
                    'e.id_estatus'
                )
                ->leftJoin(
                    'citas as c',
                    'n.id_cita',
                    '=',
                    'c.id_cita'
                )
                ->leftJoin(
                    'pagos as pg',
                    'n.id_pago',
                    '=',
                    'pg.id_pago'
                )

                // Separar notificaciones activas y archivadas.
                ->where('n.archivada', $archivadas)

                // Evitar mostrar duplicados de recordatorios SMS.
                ->where(function ($query) {

                    $query->where('n.id_tipo_notificacion', '<>', 1)
                        ->orWhereNull('n.destinatario_sms')
                        ->orWhere(function ($subquery) {

                            $subquery
                                ->where('n.id_tipo_notificacion', 1)
                                ->where(function ($destinatario) {

                                    // Priorizar el registro del paciente.
                                    $destinatario
                                        ->where(
                                            'n.destinatario_sms',
                                            'paciente'
                                        )

                                        // Si no existe el del paciente,
                                        // mostrar el de la doctora.
                                        ->orWhere(function ($alternativa) {

                                            $alternativa
                                                ->where(
                                                    'n.destinatario_sms',
                                                    'doctora'
                                                )
                                                ->whereNotExists(
                                                    function ($existe) {

                                                        $existe
                                                            ->select(DB::raw(1))
                                                            ->from(
                                                                'notificaciones as np'
                                                            )
                                                            ->whereColumn(
                                                                'np.id_cita',
                                                                'n.id_cita'
                                                            )
                                                            ->whereColumn(
                                                                'np.id_tipo_notificacion',
                                                                'n.id_tipo_notificacion'
                                                            )
                                                            ->whereColumn(
                                                                'np.titulo',
                                                                'n.titulo'
                                                            )
                                                            ->where(
                                                                'np.destinatario_sms',
                                                                'paciente'
                                                            );
                                                    }
                                                );
                                        });
                                });
                        });
                })

                ->select(
                    'n.id_notificacion',
                    'n.id_tipo_notificacion',
                    'n.id_paciente',
                    'n.id_cita',
                    'n.id_pago',
                    'n.titulo',
                    'n.mensaje',
                    'n.fecha_programada',
                    'n.fecha_envio',
                    'n.leida',
                    'n.archivada',
                    'n.id_estatus',
                    'n.destinatario_sms',
                    'tn.nombre as tipo_notificacion',
                    'p.nombre as nombre_paciente',
                    'p.apellidos as apellidos_paciente',
                    'e.descripcion as estado',
                    'c.fecha as fecha_cita',
                    'c.hora as hora_cita',
                    'pg.concepto as concepto_pago'
                )
                ->orderByDesc('n.id_notificacion')
                ->get();

            return response()->json([
                'success' => true,
                'mensaje' => $archivadas
                    ? 'Notificaciones archivadas consultadas correctamente.'
                    : 'Notificaciones consultadas correctamente.',
                'data' => $notificaciones
            ], 200);

        } catch (\Throwable $e) {

            Log::error('Error al consultar las notificaciones.', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'mensaje' => 'Error al consultar las notificaciones.',
                'error' => 'Ocurrió un error interno. Intenta nuevamente.'
            ], 500);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | OPCIONES PARA EL FORMULARIO
    |--------------------------------------------------------------------------
    */

    public function opciones()
    {
        try {

            $tipos = DB::table('tipo_notificaciones')
                ->where('id_estatus', 1)
                ->select(
                    'id_tipo_notificacion as id',
                    'nombre',
                    'descripcion',
                    'canal'
                )
                ->orderBy('nombre')
                ->get();


            // Se consultan pacientes activos e inactivos
            // para identificarlos en el buscador.
            $pacientes = DB::table('pacientes')
                ->select(
                    'id_paciente as id',
                    'nombre',
                    'apellidos',
                    'id_estatus',
                    DB::raw(
                        "CONCAT(nombre, ' ', apellidos) as nombre_completo"
                    )
                )
                ->orderBy('nombre')
                ->get();


            $citas = DB::table('citas as c')
                ->join(
                    'pacientes as p',
                    'c.id_paciente',
                    '=',
                    'p.id_paciente'
                )
                ->select(
                    'c.id_cita as id',
                    'c.id_paciente',
                    'c.fecha',
                    'c.hora',
                    'c.motivo',
                    DB::raw(
                        "CONCAT(p.nombre, ' ', p.apellidos) as nombre_paciente"
                    )
                )
                ->orderByDesc('c.fecha')
                ->orderByDesc('c.hora')
                ->get();


            $pagos = DB::table('pagos as pg')
                ->join(
                    'pacientes as p',
                    'pg.id_paciente',
                    '=',
                    'p.id_paciente'
                )
                ->select(
                    'pg.id_pago as id',
                    'pg.id_paciente',
                    'pg.concepto',
                    'pg.monto_abono',
                    'pg.fecha_pago',
                    DB::raw(
                        "CONCAT(p.nombre, ' ', p.apellidos) as nombre_paciente"
                    )
                )
                ->orderByDesc('pg.fecha_pago')
                ->get();


            $estatus = DB::table('estatus')
                ->select(
                    'id_estatus as id',
                    'descripcion as nombre'
                )
                ->orderBy('id_estatus')
                ->get();


            return response()->json([
                'success' => true,
                'mensaje' => 'Opciones consultadas correctamente.',
                'data' => [
                    'tipos' => $tipos,
                    'pacientes' => $pacientes,
                    'citas' => $citas,
                    'pagos' => $pagos,
                    'estatus' => $estatus
                ]
            ], 200);

        } catch (\Throwable $e) {

            Log::error('Error al consultar las opciones de notificaciones.', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'mensaje' => 'Error al consultar las opciones.',
                'error' => 'Ocurrió un error interno. Intenta nuevamente.'
            ], 500);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | REGISTRAR UNA NUEVA NOTIFICACIÓN
    |--------------------------------------------------------------------------
    */

    public function store(Request $request)
    {
        $validator = Validator::make(
            $request->all(),
            [
                'id_tipo_notificacion' => [
                    'required',
                    'integer',
                    'exists:tipo_notificaciones,id_tipo_notificacion'
                ],

                'id_paciente' => [
                    'required',
                    'integer',
                    'exists:pacientes,id_paciente'
                ],

                'id_cita' => [
                    'nullable',
                    'integer',
                    'exists:citas,id_cita'
                ],

                'id_pago' => [
                    'nullable',
                    'integer',
                    'exists:pagos,id_pago'
                ],

                'titulo' => [
                    'required',
                    'string',
                    'max:150'
                ],

                'mensaje' => [
                    'required',
                    'string'
                ],

                'fecha_programada' => [
                    'nullable',
                    'date'
                ],

                'id_estatus' => [
                    'required',
                    'integer',
                    'exists:estatus,id_estatus'
                ]
            ],
            [
                'id_tipo_notificacion.required' =>
                    'Debes seleccionar un tipo de notificación.',

                'id_paciente.required' =>
                    'Debes seleccionar un paciente.',

                'titulo.required' =>
                    'El título es obligatorio.',

                'mensaje.required' =>
                    'El mensaje es obligatorio.',

                'id_estatus.required' =>
                    'Debes seleccionar un estado.'
            ]
        );


        if ($validator->fails()) {

            return response()->json([
                'success' => false,
                'mensaje' => 'Verifica los datos del formulario.',
                'errores' => $validator->errors()
            ], 422);
        }


        try {

            // Verificar que el paciente esté activo.
            $estatusPaciente = DB::table('pacientes')
                ->where('id_paciente', $request->id_paciente)
                ->value('id_estatus');

            if ((int) $estatusPaciente !== 1) {

                return response()->json([
                    'success' => false,
                    'mensaje' => 'No se puede registrar una notificación para un paciente inactivo.',
                    'errores' => [
                        'id_paciente' => [
                            'No se puede registrar una notificación para un paciente inactivo.'
                        ]
                    ]
                ], 422);
            }


            // Verificar que la cita pertenezca al paciente seleccionado.
            if ($request->filled('id_cita')) {

                $citaValida = DB::table('citas')
                    ->where('id_cita', $request->id_cita)
                    ->where('id_paciente', $request->id_paciente)
                    ->exists();

                if (!$citaValida) {

                    return response()->json([
                        'success' => false,
                        'mensaje' => 'La cita seleccionada no pertenece al paciente indicado.'
                    ], 422);
                }
            }


            // Verificar que el pago pertenezca al paciente seleccionado.
            if ($request->filled('id_pago')) {

                $pagoValido = DB::table('pagos')
                    ->where('id_pago', $request->id_pago)
                    ->where('id_paciente', $request->id_paciente)
                    ->exists();

                if (!$pagoValido) {

                    return response()->json([
                        'success' => false,
                        'mensaje' => 'El pago seleccionado no pertenece al paciente indicado.'
                    ], 422);
                }
            }


            $idNotificacion = DB::table('notificaciones')
                ->insertGetId(
                    [
                        'id_tipo_notificacion' =>
                            $request->id_tipo_notificacion,

                        'id_paciente' =>
                            $request->id_paciente,

                        'id_cita' =>
                            $request->id_cita ?: null,

                        'id_pago' =>
                            $request->id_pago ?: null,

                        'titulo' =>
                            trim($request->titulo),

                        'mensaje' =>
                            trim($request->mensaje),

                        'fecha_programada' =>
                            $request->fecha_programada ?: null,

                        'fecha_envio' => null,

                        'leida' => false,

                        'archivada' => false,

                        'id_estatus' =>
                            $request->id_estatus
                    ],
                    'id_notificacion'
                );


            $registro = DB::table('notificaciones')
                ->where(
                    'id_notificacion',
                    $idNotificacion
                )
                ->first();


            return response()->json([
                'success' => true,
                'mensaje' =>
                    'La notificación se registró correctamente.',
                'data' => $registro
            ], 201);

        } catch (\Throwable $e) {

            Log::error('Error al registrar una notificación.', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'mensaje' =>
                    'No fue posible registrar la notificación.',
                'error' => 'Ocurrió un error interno. Intenta nuevamente.'
            ], 500);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | EDITAR NOTIFICACIÓN
    |--------------------------------------------------------------------------
    */

    public function update(Request $request, $id)
    {
        $validator = Validator::make(
            $request->all(),
            [
                'id_tipo_notificacion' => [
                    'required',
                    'integer',
                    'exists:tipo_notificaciones,id_tipo_notificacion'
                ],

                'id_paciente' => [
                    'required',
                    'integer',
                    'exists:pacientes,id_paciente'
                ],

                'id_cita' => [
                    'nullable',
                    'integer',
                    'exists:citas,id_cita'
                ],

                'id_pago' => [
                    'nullable',
                    'integer',
                    'exists:pagos,id_pago'
                ],

                'titulo' => [
                    'required',
                    'string',
                    'max:150'
                ],

                'mensaje' => [
                    'required',
                    'string'
                ],

                'fecha_programada' => [
                    'nullable',
                    'date'
                ],

                'id_estatus' => [
                    'required',
                    'integer',
                    'exists:estatus,id_estatus'
                ]
            ],
            [
                'id_tipo_notificacion.required' =>
                    'Debes seleccionar un tipo de notificación.',

                'id_paciente.required' =>
                    'Debes seleccionar un paciente.',

                'titulo.required' =>
                    'El título es obligatorio.',

                'mensaje.required' =>
                    'El mensaje es obligatorio.',

                'id_estatus.required' =>
                    'Debes seleccionar un estado.'
            ]
        );


        if ($validator->fails()) {

            return response()->json([
                'success' => false,
                'mensaje' => 'Verifica los datos del formulario.',
                'errores' => $validator->errors()
            ], 422);
        }


        try {

            $existe = DB::table('notificaciones')
                ->where(
                    'id_notificacion',
                    $id
                )
                ->exists();


            if (!$existe) {

                return response()->json([
                    'success' => false,
                    'mensaje' =>
                        'La notificación que intentas editar no existe.'
                ], 404);
            }


            // Verificar que la cita pertenezca al paciente seleccionado.
            if ($request->filled('id_cita')) {

                $citaValida = DB::table('citas')
                    ->where('id_cita', $request->id_cita)
                    ->where('id_paciente', $request->id_paciente)
                    ->exists();

                if (!$citaValida) {

                    return response()->json([
                        'success' => false,
                        'mensaje' => 'La cita seleccionada no pertenece al paciente indicado.'
                    ], 422);
                }
            }


            // Verificar que el pago pertenezca al paciente seleccionado.
            if ($request->filled('id_pago')) {

                $pagoValido = DB::table('pagos')
                    ->where('id_pago', $request->id_pago)
                    ->where('id_paciente', $request->id_paciente)
                    ->exists();

                if (!$pagoValido) {

                    return response()->json([
                        'success' => false,
                        'mensaje' => 'El pago seleccionado no pertenece al paciente indicado.'
                    ], 422);
                }
            }


            DB::table('notificaciones')
                ->where(
                    'id_notificacion',
                    $id
                )
                ->update(
                    [
                        'id_tipo_notificacion' =>
                            $request->id_tipo_notificacion,

                        'id_paciente' =>
                            $request->id_paciente,

                        'id_cita' =>
                            $request->id_cita ?: null,

                        'id_pago' =>
                            $request->id_pago ?: null,

                        'titulo' =>
                            trim($request->titulo),

                        'mensaje' =>
                            trim($request->mensaje),

                        'fecha_programada' =>
                            $request->fecha_programada ?: null,

                        'id_estatus' =>
                            $request->id_estatus
                    ]
                );


            $registro = DB::table('notificaciones')
                ->where(
                    'id_notificacion',
                    $id
                )
                ->first();


            return response()->json([
                'success' => true,
                'mensaje' =>
                    'La notificación se actualizó correctamente.',
                'data' => $registro
            ], 200);

        } catch (\Throwable $e) {

            Log::error('Error al actualizar una notificación.', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'mensaje' =>
                    'No fue posible actualizar la notificación.',
                'error' => 'Ocurrió un error interno. Intenta nuevamente.'
            ], 500);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | MARCAR NOTIFICACIÓN COMO LEÍDA
    |--------------------------------------------------------------------------
    */

    public function marcarLeida($id)
    {
        try {

            $existe = DB::table('notificaciones')
                ->where('id_notificacion', $id)
                ->exists();


            if (!$existe) {

                return response()->json([
                    'success' => false,
                    'mensaje' => 'La notificación no existe.'
                ], 404);
            }


            DB::table('notificaciones')
                ->where('id_notificacion', $id)
                ->update([
                    'leida' => true
                ]);


            return response()->json([
                'success' => true,
                'mensaje' =>
                    'La notificación se marcó como leída.'
            ], 200);

        } catch (\Throwable $e) {

            return response()->json([
                'success' => false,
                'mensaje' =>
                    'No fue posible marcar la notificación como leída.',
                'error' => $e->getMessage()
            ], 500);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | ARCHIVAR NOTIFICACIÓN
    |--------------------------------------------------------------------------
    */

    public function archivar($id)
    {
        try {

            $existe = DB::table('notificaciones')
                ->where('id_notificacion', $id)
                ->exists();


            if (!$existe) {

                return response()->json([
                    'success' => false,
                    'mensaje' => 'La notificación no existe.'
                ], 404);
            }


            DB::table('notificaciones')
                ->where('id_notificacion', $id)
                ->update([
                    'archivada' => true
                ]);


            return response()->json([
                'success' => true,
                'mensaje' =>
                    'La notificación se archivó correctamente.'
            ], 200);

        } catch (\Throwable $e) {

            return response()->json([
                'success' => false,
                'mensaje' =>
                    'No fue posible archivar la notificación.',
                'error' => $e->getMessage()
            ], 500);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | DESARCHIVAR NOTIFICACIÓN
    |--------------------------------------------------------------------------
    */

    public function desarchivar($id)
    {
        try {

            $existe = DB::table('notificaciones')
                ->where('id_notificacion', $id)
                ->exists();


            if (!$existe) {

                return response()->json([
                    'success' => false,
                    'mensaje' => 'La notificación no existe.'
                ], 404);
            }


            DB::table('notificaciones')
                ->where('id_notificacion', $id)
                ->update([
                    'archivada' => false
                ]);


            return response()->json([
                'success' => true,
                'mensaje' =>
                    'La notificación se recuperó correctamente.'
            ], 200);

        } catch (\Throwable $e) {

            return response()->json([
                'success' => false,
                'mensaje' =>
                    'No fue posible recuperar la notificación.',
                'error' => $e->getMessage()
            ], 500);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | ELIMINAR NOTIFICACIÓN DEFINITIVAMENTE
    |--------------------------------------------------------------------------
    */

    public function destroy($id)
    {
        try {

            $notificacion = DB::table('notificaciones')
                ->where(
                    'id_notificacion',
                    $id
                )
                ->first();


            if (!$notificacion) {

                return response()->json([
                    'success' => false,
                    'mensaje' =>
                        'La notificación que intentas eliminar no existe.'
                ], 404);
            }


            DB::table('notificaciones')
                ->where(
                    'id_notificacion',
                    $id
                )
                ->delete();


            return response()->json([
                'success' => true,
                'mensaje' =>
                    'La notificación se eliminó definitivamente.'
            ], 200);

        } catch (\Throwable $e) {

            Log::error('Error al eliminar una notificación.', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'mensaje' =>
                    'No fue posible eliminar la notificación.',
                'error' => 'Ocurrió un error interno. Intenta nuevamente.'
            ], 500);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | LISTAR NOTIFICACIONES PARA SECRETARÍA
    |--------------------------------------------------------------------------
    */

    public function indexSecretaria(Request $request)
    {
        try {

            // Por defecto se consultan las notificaciones activas.
            // Si archivadas=true, se consultan las archivadas.
            $archivadas = $request->boolean('archivadas', false);

            $notificaciones = DB::table('notificaciones as n')
                ->join(
                    'tipo_notificaciones as tn',
                    'n.id_tipo_notificacion',
                    '=',
                    'tn.id_tipo_notificacion'
                )
                ->join(
                    'pacientes as p',
                    'n.id_paciente',
                    '=',
                    'p.id_paciente'
                )
                ->join(
                    'estatus as e',
                    'n.id_estatus',
                    '=',
                    'e.id_estatus'
                )
                ->leftJoin(
                    'citas as c',
                    'n.id_cita',
                    '=',
                    'c.id_cita'
                )
                ->leftJoin(
                    'pagos as pg',
                    'n.id_pago',
                    '=',
                    'pg.id_pago'
                )

                // Separar notificaciones activas y archivadas.
                ->where('n.archivada', $archivadas)

                // Evitar mostrar duplicados de recordatorios SMS.
                ->where(function ($query) {

                    $query->where('n.id_tipo_notificacion', '<>', 1)
                        ->orWhereNull('n.destinatario_sms')
                        ->orWhere(function ($subquery) {

                            $subquery
                                ->where('n.id_tipo_notificacion', 1)
                                ->where(function ($destinatario) {

                                    // Priorizar el registro del paciente.
                                    $destinatario
                                        ->where(
                                            'n.destinatario_sms',
                                            'paciente'
                                        )

                                        // Si no existe el del paciente,
                                        // mostrar el de la doctora.
                                        ->orWhere(function ($alternativa) {

                                            $alternativa
                                                ->where(
                                                    'n.destinatario_sms',
                                                    'doctora'
                                                )
                                                ->whereNotExists(
                                                    function ($existe) {

                                                        $existe
                                                            ->select(DB::raw(1))
                                                            ->from(
                                                                'notificaciones as np'
                                                            )
                                                            ->whereColumn(
                                                                'np.id_cita',
                                                                'n.id_cita'
                                                            )
                                                            ->whereColumn(
                                                                'np.id_tipo_notificacion',
                                                                'n.id_tipo_notificacion'
                                                            )
                                                            ->whereColumn(
                                                                'np.titulo',
                                                                'n.titulo'
                                                            )
                                                            ->where(
                                                                'np.destinatario_sms',
                                                                'paciente'
                                                            );
                                                    }
                                                );
                                        });
                                });
                        });
                })

                ->select(
                    'n.id_notificacion',
                    'n.id_tipo_notificacion',
                    'n.id_paciente',
                    'n.id_cita',
                    'n.id_pago',
                    'n.titulo',
                    'n.mensaje',
                    'n.fecha_programada',
                    'n.fecha_envio',

                    // Secretaría utiliza su propio estado de lectura.
                    'n.leida_secretaria as leida',

                    'n.archivada',
                    'n.id_estatus',
                    'n.destinatario_sms',
                    'tn.nombre as tipo_notificacion',
                    'p.nombre as nombre_paciente',
                    'p.apellidos as apellidos_paciente',
                    'e.descripcion as estado',
                    'c.fecha as fecha_cita',
                    'c.hora as hora_cita',
                    'pg.concepto as concepto_pago'
                )
                ->orderByDesc('n.id_notificacion')
                ->get();

            return response()->json([
                'success' => true,
                'mensaje' => $archivadas
                    ? 'Notificaciones archivadas de Secretaría consultadas correctamente.'
                    : 'Notificaciones de Secretaría consultadas correctamente.',
                'data' => $notificaciones
            ], 200);

        } catch (\Throwable $e) {

            Log::error('Error al consultar las notificaciones de Secretaría.', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'mensaje' => 'Error al consultar las notificaciones de Secretaría.',
                'error' => 'Ocurrió un error interno. Intenta nuevamente.'
            ], 500);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | MARCAR NOTIFICACIÓN COMO LEÍDA PARA SECRETARÍA
    |--------------------------------------------------------------------------
    */

    public function marcarLeidaSecretaria($id)
    {
        try {

            $existe = DB::table('notificaciones')
                ->where('id_notificacion', $id)
                ->exists();

            if (!$existe) {

                return response()->json([
                    'success' => false,
                    'mensaje' => 'La notificación no existe.'
                ], 404);
            }

            // No modifica n.leida, que continúa perteneciendo a Doctora.
            DB::table('notificaciones')
                ->where('id_notificacion', $id)
                ->update([
                    'leida_secretaria' => true
                ]);

            return response()->json([
                'success' => true,
                'mensaje' => 'La notificación se marcó como leída para Secretaría.'
            ], 200);

        } catch (\Throwable $e) {

            Log::error('Error al marcar como leída una notificación de Secretaría.', [
                'id_notificacion' => $id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'mensaje' => 'No fue posible marcar la notificación como leída para Secretaría.',
                'error' => 'Ocurrió un error interno. Intenta nuevamente.'
            ], 500);
        }
    }

}
