<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class NotificacionesController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | LISTAR NOTIFICACIONES
    |--------------------------------------------------------------------------
    */

    public function index()
    {
        try {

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
                    'n.id_estatus',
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
                'mensaje' => 'Notificaciones consultadas correctamente.',
                'data' => $notificaciones
            ], 200);

        } catch (\Throwable $e) {

            return response()->json([
                'success' => false,
                'mensaje' => 'Error al consultar las notificaciones.',
                'error' => $e->getMessage()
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


            $pacientes = DB::table('pacientes')
                ->where('id_estatus', 1)
                ->select(
                    'id_paciente as id',
                    'nombre',
                    'apellidos',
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

            return response()->json([
                'success' => false,
                'mensaje' => 'Error al consultar las opciones.',
                'error' => $e->getMessage()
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

            return response()->json([
                'success' => false,
                'mensaje' =>
                    'No fue posible registrar la notificación.',
                'error' => $e->getMessage()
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

            return response()->json([
                'success' => false,
                'mensaje' =>
                    'No fue posible actualizar la notificación.',
                'error' => $e->getMessage()
            ], 500);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | ELIMINAR NOTIFICACIÓN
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
                    'La notificación se eliminó correctamente.'
            ], 200);

        } catch (\Throwable $e) {

            return response()->json([
                'success' => false,
                'mensaje' =>
                    'No fue posible eliminar la notificación.',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}