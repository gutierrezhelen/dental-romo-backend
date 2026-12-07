<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Acceso;
use App\Models\Paciente;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * INICIAR SESIÓN
     */
    public function login(Request $request)
    {
        // Validar que los datos recibidos tengan el formato esperado.
        $request->validate([
            'nombre_usuario' => ['nullable', 'string', 'max:255'],
            'correo' => ['nullable', 'string', 'max:255'],
            'usuario' => ['nullable', 'string', 'max:255'],
            'contrasena' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);

        // Obtener el identificador de acceso proporcionado.
        $identificador = $request->input('nombre_usuario');

        if (!is_string($identificador) || trim($identificador) === '') {
            $identificador = $request->input('correo');
        }

        if (!is_string($identificador) || trim($identificador) === '') {
            $identificador = $request->input('usuario');
        }

        // Obtener la contraseña proporcionada.
        $contrasena = $request->input('contrasena');

        if (!is_string($contrasena) || $contrasena === '') {
            $contrasena = $request->input('password');
        }

        // Comprobar que ambos datos sean válidos.
        if (
            !is_string($identificador) ||
            trim($identificador) === '' ||
            !is_string($contrasena) ||
            $contrasena === ''
        ) {
            return response()->json([
                'message' => 'Debes proporcionar tu usuario/correo y contraseña.',
            ], 422);
        }

        // Eliminar espacios al inicio y al final del identificador.
        $identificador = trim($identificador);

        // Buscar primero por nombre de usuario.
        $acceso = Acceso::where(
            'nombre_usuario',
            $identificador
        )
            ->where('id_estatus', 1)
            ->first();

        // Si no existe, buscar por correo.
        if (!$acceso) {

            $usuarioPorCorreo = Usuario::where(
                'correo',
                $identificador
            )
                ->where('id_estatus', 1)
                ->first();

            if ($usuarioPorCorreo && $usuarioPorCorreo->id_acceso) {

                $acceso = Acceso::where(
                    'id_acceso',
                    $usuarioPorCorreo->id_acceso
                )
                    ->where('id_estatus', 1)
                    ->first();
            }
        }

        if (!$acceso) {
            return response()->json([
                'message' => 'Credenciales incorrectas o cuenta inactiva.',
            ], 401);
        }

        // Comprobar contraseña.
        if (!Hash::check($contrasena, $acceso->contrasena)) {
            return response()->json([
                'message' => 'Credenciales incorrectas o cuenta inactiva.',
            ], 401);
        }

        // Obtener el usuario relacionado con el acceso.
        $usuario = Usuario::where(
            'id_acceso',
            $acceso->id_acceso
        )
            ->where('id_estatus', 1)
            ->first();

        if (!$usuario) {
            return response()->json([
                'message' => 'No se encontró un usuario activo relacionado con esta cuenta.',
            ], 403);
        }

        $rol = (int) $usuario->id_rol;

        if (!in_array($rol, [1, 2, 3], true)) {
            return response()->json([
                'message' => 'La cuenta no tiene un rol válido.',
            ], 403);
        }

        /*
         * Buscar paciente únicamente por correo.
         * Nunca utilizar el teléfono para asociar cuentas.
         */
        $paciente = null;

        if ($rol === 3 && !empty($usuario->correo)) {

            $paciente = Paciente::where(
                'correo',
                trim($usuario->correo)
            )->first();
        }

        // Generar token de Sanctum.
        $token = $acceso
            ->createToken('auth_token')
            ->plainTextToken;

        return response()->json([

            'access_token' => $token,
            'token'        => $token,
            'token_type'   => 'Bearer',

            'user' => [
                'id_usuario'      => $usuario->id_usuario,
                'id_acceso'       => $acceso->id_acceso,
                'nombre_usuario'  => $acceso->nombre_usuario,
                'id_tipo'         => (int) $acceso->id_tipo_usuario,
                'id_tipo_usuario' => (int) $acceso->id_tipo_usuario,
                'id_rol'          => $rol,

                'nombre' => trim(
                    $usuario->nombre . ' ' . $usuario->apellidos
                ),

                'correo' => $usuario->correo,
                'telefono' => $usuario->telefono,

                'id_paciente' => $paciente->id_paciente ?? null,
            ],

        ], 200);
    }

    /**
     * CERRAR SESIÓN
     */
    public function logout(Request $request)
    {
        $usuario = $request->user();

        if ($usuario) {

            $token = $usuario->currentAccessToken();

            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }
        }

        return response()->json([
            'message' => 'Sesión cerrada exitosamente.',
        ], 200);
    }
}
