<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PerfilDoctoraController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | OBTENER PERFIL
    |--------------------------------------------------------------------------
    */

    public function show(Request $request)
    {
        $acceso = $request->user();

        if (!$acceso) {
            return response()->json([
                'message' => 'Debes iniciar sesión para consultar tu perfil.'
            ], 401);
        }

        $usuario = $acceso->usuario;

        if (!$usuario) {
            return response()->json([
                'message' => 'No se encontró información relacionada con tu cuenta.'
            ], 404);
        }

        return response()->json([
            'usuario' => [
                'id_usuario' => $usuario->id_usuario,
                'nombre' => $usuario->nombre,
                'apellidos' => $usuario->apellidos,
                'telefono' => $usuario->telefono,
                'correo' => $usuario->correo,
            ]
        ], 200);
    }

    /*
    |--------------------------------------------------------------------------
    | ACTUALIZAR PERFIL
    |--------------------------------------------------------------------------
    */

    public function update(Request $request)
    {
        $acceso = $request->user();

        if (!$acceso) {
            return response()->json([
                'message' => 'Debes iniciar sesión para actualizar tu perfil.'
            ], 401);
        }

        $usuario = $acceso->usuario;

        if (!$usuario) {
            return response()->json([
                'message' => 'No se encontró información relacionada con tu cuenta.'
            ], 404);
        }

        $validator = Validator::make(
            $request->all(),
            [
                'nombre' => [
                    'required',
                    'string',
                    'max:100',
                ],

                'apellidos' => [
                    'required',
                    'string',
                    'max:150',
                ],

                'telefono' => [
                    'nullable',
                    'string',
                    'max:20',
                ],

                'correo' => [
                    'required',
                    'email',
                    'max:150',
                    Rule::unique('usuarios', 'correo')
                        ->ignore($usuario->id_usuario, 'id_usuario'),
                ],
            ],
            [
                'nombre.required' =>
                    'El nombre es obligatorio.',

                'apellidos.required' =>
                    'Los apellidos son obligatorios.',

                'correo.required' =>
                    'El correo electrónico es obligatorio.',

                'correo.email' =>
                    'Ingresa un correo electrónico válido.',

                'correo.unique' =>
                    'Este correo electrónico ya está registrado.',

                'telefono.max' =>
                    'El teléfono no puede superar los 20 caracteres.',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Verifica la información ingresada.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $usuario->nombre = trim($request->nombre);

        $usuario->apellidos = trim($request->apellidos);

        $usuario->telefono = $request->filled('telefono')
            ? trim($request->telefono)
            : null;

        $usuario->correo = trim($request->correo);

        $usuario->save();

        return response()->json([
            'message' => 'Tu perfil se actualizó correctamente.',

            'usuario' => [
                'id_usuario' => $usuario->id_usuario,
                'nombre' => $usuario->nombre,
                'apellidos' => $usuario->apellidos,
                'telefono' => $usuario->telefono,
                'correo' => $usuario->correo,
            ]
        ], 200);
    }
}
