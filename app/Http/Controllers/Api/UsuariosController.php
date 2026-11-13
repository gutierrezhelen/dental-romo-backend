<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UsuariosController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | LISTAR USUARIOS
    |--------------------------------------------------------------------------
    */
    public function index()
    {
        $usuarios = DB::table('usuarios as u')
            ->leftJoin('acceso as a', 'a.id_acceso', '=', 'u.id_acceso')
            ->leftJoin('roles as r', 'r.id_rol', '=', 'u.id_rol')
            ->leftJoin('estatus as e', 'e.id_estatus', '=', 'u.id_estatus')
            ->select(
                'u.id_usuario',
                'u.nombre',
                'u.apellidos',
                'u.telefono',
                'u.correo',
                'u.fecha_registro',
                'u.id_rol',
                'u.id_estatus',
                'u.id_acceso',
                'a.nombre_usuario',
                'r.nombre_rol',
                DB::raw("COALESCE(e.descripcion, e.clave_estatus, 'Sin estado') as estado")
            )
            ->orderBy('u.id_usuario', 'desc')
            ->get();

        return response()->json($usuarios);
    }

    /*
    |--------------------------------------------------------------------------
    | OPCIONES PARA EL FORMULARIO DE USUARIOS
    |--------------------------------------------------------------------------
    */
    public function opciones()
    {
        $roles = DB::table('roles')
            ->select('id_rol', 'nombre_rol')
            ->orderBy('nombre_rol')
            ->get()
            ->map(function ($rol) {
                return [
                    'id' => $rol->id_rol,
                    'label' => $rol->nombre_rol,
                ];
            });

        $estatus = DB::table('estatus')
            ->select('id_estatus', 'clave_estatus', 'descripcion')
            ->orderBy('id_estatus')
            ->get()
            ->map(function ($estado) {
                return [
                    'id' => $estado->id_estatus,
                    'label' => $estado->descripcion ?: $estado->clave_estatus,
                ];
            });

        return response()->json([
            'roles' => $roles,
            'estatus' => $estatus,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | REGISTRAR NUEVO USUARIO
    |--------------------------------------------------------------------------
    */
    public function store(Request $request)
    {
        $datos = $request->validate([
            'nombre' => 'required|string|max:100',
            'apellidos' => 'required|string|max:100',
            'telefono' => 'required|string|max:20',
            'correo' => 'nullable|email|max:100|unique:usuarios,correo',
            'nombre_usuario' => 'required|string|max:50|unique:acceso,nombre_usuario',
            'contrasena' => 'required|string|min:6|max:100',
            'id_rol' => 'required|integer|exists:roles,id_rol',
            'id_estatus' => 'required|integer|exists:estatus,id_estatus',
        ]);

        $nombreRol = DB::table('roles')
            ->where('id_rol', $datos['id_rol'])
            ->value('nombre_rol');

        $tipoUsuarioId = $this->resolverTipoUsuario($nombreRol);

        return DB::transaction(function () use ($datos, $tipoUsuarioId) {

            $idAcceso = DB::table('acceso')->insertGetId([
                'nombre_usuario' => $datos['nombre_usuario'],
                'contrasena' => Hash::make($datos['contrasena']),
                'id_tipo_usuario' => $tipoUsuarioId,
                'id_estatus' => $datos['id_estatus'],
            ], 'id_acceso');

            $idUsuario = DB::table('usuarios')->insertGetId([
                'nombre' => $datos['nombre'],
                'apellidos' => $datos['apellidos'],
                'telefono' => $datos['telefono'],
                'correo' => $datos['correo'] ?? null,
                'fecha_registro' => now(),
                'id_rol' => $datos['id_rol'],
                'id_acceso' => $idAcceso,
                'id_estatus' => $datos['id_estatus'],
            ], 'id_usuario');

            return response()->json([
                'message' => 'Usuario registrado correctamente.',
                'id_usuario' => $idUsuario,
                'id_acceso' => $idAcceso,
            ], 201);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | ACTUALIZAR USUARIO
    |--------------------------------------------------------------------------
    */
    public function update(Request $request, $id)
    {
        $usuario = DB::table('usuarios')
            ->where('id_usuario', $id)
            ->first();

        if (!$usuario) {
            return response()->json([
                'message' => 'No se encontró el usuario que deseas editar.',
            ], 404);
        }

        $datos = $request->validate([
            'nombre' => 'required|string|max:100',
            'apellidos' => 'required|string|max:100',
            'telefono' => 'required|string|max:20',

            'correo' => [
                'nullable',
                'email',
                'max:100',
                Rule::unique('usuarios', 'correo')
                    ->ignore($id, 'id_usuario'),
            ],

            'nombre_usuario' => [
                'required',
                'string',
                'max:50',
                Rule::unique('acceso', 'nombre_usuario')
                    ->ignore($usuario->id_acceso, 'id_acceso'),
            ],

            // La contraseña es opcional al editar.
            'contrasena' => 'nullable|string|min:6|max:100',

            'id_rol' => 'required|integer|exists:roles,id_rol',
            'id_estatus' => 'required|integer|exists:estatus,id_estatus',
        ]);

        $nombreRol = DB::table('roles')
            ->where('id_rol', $datos['id_rol'])
            ->value('nombre_rol');

        $tipoUsuarioId = $this->resolverTipoUsuario($nombreRol);

        DB::transaction(function () use (
            $datos,
            $usuario,
            $tipoUsuarioId
        ) {
            DB::table('usuarios')
                ->where('id_usuario', $usuario->id_usuario)
                ->update([
                    'nombre' => $datos['nombre'],
                    'apellidos' => $datos['apellidos'],
                    'telefono' => $datos['telefono'],
                    'correo' => $datos['correo'] ?? null,
                    'id_rol' => $datos['id_rol'],
                    'id_estatus' => $datos['id_estatus'],
                ]);

            $datosAcceso = [
                'nombre_usuario' => $datos['nombre_usuario'],
                'id_tipo_usuario' => $tipoUsuarioId,
                'id_estatus' => $datos['id_estatus'],
            ];

            if (!empty($datos['contrasena'])) {
                $datosAcceso['contrasena'] = Hash::make(
                    $datos['contrasena']
                );
            }

            DB::table('acceso')
                ->where('id_acceso', $usuario->id_acceso)
                ->update($datosAcceso);
        });

        return response()->json([
            'message' => 'Usuario actualizado correctamente.',
        ], 200);
    }

    /*
    |--------------------------------------------------------------------------
    | LISTAR PERSONAL MÉDICO
    |--------------------------------------------------------------------------
    */
    public function personalMedico()
    {
        $personal = DB::table('dentistas as d')
            ->join('usuarios as u', 'u.id_usuario', '=', 'd.id_usuario')
            ->leftJoin('estatus as e', 'e.id_estatus', '=', 'd.id_estatus')
            ->select(
                'd.id_dentista',
                'd.id_usuario',
                'd.cedula_profesional',
                'd.especialidad',
                'd.horario_atencion',
                'd.id_estatus',
                'u.nombre',
                'u.apellidos',
                'u.correo',
                DB::raw("COALESCE(e.descripcion, e.clave_estatus, 'Sin estado') as estado")
            )
            ->orderBy('u.nombre')
            ->get();

        return response()->json($personal);
    }

    /*
    |--------------------------------------------------------------------------
    | OPCIONES PARA REGISTRAR PERSONAL MÉDICO
    |--------------------------------------------------------------------------
    */
    public function opcionesPersonalMedico()
    {
        $usuarios = DB::table('usuarios as u')
            ->leftJoin('dentistas as d', 'd.id_usuario', '=', 'u.id_usuario')
            ->leftJoin('acceso as a', 'a.id_acceso', '=', 'u.id_acceso')
            ->whereNull('d.id_dentista')
            ->whereNotNull('u.id_acceso')
            ->orderBy('u.nombre')
            ->get([
                'u.id_usuario',
                'u.nombre',
                'u.apellidos',
                'u.correo',
                'a.nombre_usuario',
            ])
            ->map(function ($usuario) {
                return [
                    'id' => $usuario->id_usuario,
                    'label' => trim(
                        $usuario->nombre . ' ' . $usuario->apellidos
                    ) . ($usuario->correo ? ' · ' . $usuario->correo : ''),
                    'nombre_usuario' => $usuario->nombre_usuario,
                ];
            });

        $estatus = DB::table('estatus')
            ->select('id_estatus', 'clave_estatus', 'descripcion')
            ->orderBy('id_estatus')
            ->get()
            ->map(function ($estado) {
                return [
                    'id' => $estado->id_estatus,
                    'label' => $estado->descripcion ?: $estado->clave_estatus,
                ];
            });

        return response()->json([
            'usuarios' => $usuarios,
            'estatus' => $estatus,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | REGISTRAR PERSONAL MÉDICO
    |--------------------------------------------------------------------------
    */
    public function storePersonalMedico(Request $request)
    {
        $datos = $request->validate([
            'id_usuario' => [
                'required',
                'integer',
                'exists:usuarios,id_usuario',
                Rule::unique('dentistas', 'id_usuario'),
            ],

            'cedula_profesional' => [
                'required',
                'string',
                'max:50',
                'unique:dentistas,cedula_profesional',
            ],

            'especialidad' => 'required|string|max:100',
            'horario_atencion' => 'required|string',
            'id_estatus' => 'required|integer|exists:estatus,id_estatus',
        ], [
            'id_usuario.unique' =>
                'El usuario seleccionado ya está registrado como personal médico.',

            'cedula_profesional.unique' =>
                'La cédula profesional ya está registrada.',
        ]);

        $idDentista = DB::table('dentistas')->insertGetId([
            'id_usuario' => $datos['id_usuario'],
            'cedula_profesional' => $datos['cedula_profesional'],
            'especialidad' => $datos['especialidad'],
            'horario_atencion' => $datos['horario_atencion'],
            'id_estatus' => $datos['id_estatus'],
        ], 'id_dentista');

        return response()->json([
            'message' => 'Personal médico registrado correctamente.',
            'id_dentista' => $idDentista,
        ], 201);
    }

    /*
    |--------------------------------------------------------------------------
    | ACTUALIZAR PERSONAL MÉDICO
    |--------------------------------------------------------------------------
    */
    public function updatePersonalMedico(Request $request, $id)
    {
        $dentista = DB::table('dentistas')
            ->where('id_dentista', $id)
            ->first();

        if (!$dentista) {
            return response()->json([
                'message' => 'No se encontró el personal médico que deseas editar.',
            ], 404);
        }

        $datos = $request->validate([
            'cedula_profesional' => [
                'required',
                'string',
                'max:50',
                Rule::unique('dentistas', 'cedula_profesional')
                    ->ignore($id, 'id_dentista'),
            ],

            'especialidad' => 'required|string|max:100',
            'horario_atencion' => 'required|string',
            'id_estatus' => 'required|integer|exists:estatus,id_estatus',
        ], [
            'cedula_profesional.unique' =>
                'La cédula profesional ya está registrada.',
        ]);

        DB::table('dentistas')
            ->where('id_dentista', $id)
            ->update([
                'cedula_profesional' => $datos['cedula_profesional'],
                'especialidad' => $datos['especialidad'],
                'horario_atencion' => $datos['horario_atencion'],
                'id_estatus' => $datos['id_estatus'],
            ]);

        return response()->json([
            'message' => 'Personal médico actualizado correctamente.',
        ], 200);
    }

    /*
    |--------------------------------------------------------------------------
    | RELACIONAR ROL CON TIPO DE USUARIO
    |--------------------------------------------------------------------------
    */
    private function resolverTipoUsuario(?string $nombreRol): int
    {
        $normalizar = function ($texto) {
            $texto = mb_strtolower(trim((string) $texto), 'UTF-8');
            $texto = iconv(
                'UTF-8',
                'ASCII//TRANSLIT//IGNORE',
                $texto
            ) ?: $texto;

            return preg_replace('/[^a-z0-9]+/', '', $texto);
        };

        $rol = $normalizar($nombreRol);

        $tipos = DB::table('tipo_usuarios')
            ->select('id_tipo_usuario', 'tipo_usuario')
            ->get();

        $equivalencias = [
            'medico' => [
                'medico',
                'doctora',
                'doctor',
                'dentista',
                'personalmedico',
            ],
            'doctora' => [
                'doctora',
                'doctor',
                'medico',
                'dentista',
                'personalmedico',
            ],
            'doctor' => [
                'doctor',
                'doctora',
                'medico',
                'dentista',
                'personalmedico',
            ],
            'administrador' => ['administrador', 'admin'],
            'admin' => ['admin', 'administrador'],
            'recepcionista' => ['recepcionista'],
            'paciente' => ['paciente', 'cliente'],
            'cliente' => ['cliente', 'paciente'],
        ];

        $busqueda = $equivalencias[$rol] ?? [$rol];

        foreach ($tipos as $tipo) {
            $nombreTipo = $normalizar($tipo->tipo_usuario);

            if (
                in_array($nombreTipo, $busqueda, true) ||
                in_array(
                    $rol,
                    $equivalencias[$nombreTipo] ?? [],
                    true
                )
            ) {
                return (int) $tipo->id_tipo_usuario;
            }
        }

        throw ValidationException::withMessages([
            'id_rol' =>
                'No se encontró un tipo de cuenta compatible con el rol seleccionado. Revisa los nombres de roles y tipos de usuario.',
        ]);
    }
}
