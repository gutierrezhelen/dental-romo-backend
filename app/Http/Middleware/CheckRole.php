<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        // Obtener la cuenta autenticada mediante Sanctum.
        $acceso = $request->user();

        // Comprobar que exista una cuenta autenticada.
        if (!$acceso) {
            return response()->json([
                'message' => 'No estás autenticado.',
            ], 401);
        }

        // Comprobar que la cuenta de acceso esté activa.
        if ((int) $acceso->id_estatus !== 1) {
            return response()->json([
                'message' => 'La cuenta se encuentra inactiva.',
            ], 403);
        }

        // Obtener el usuario relacionado con la cuenta.
        $usuario = $acceso->usuario;

        // Comprobar que exista un usuario relacionado.
        if (!$usuario) {
            return response()->json([
                'message' => 'No se encontró el usuario relacionado con esta cuenta.',
            ], 403);
        }

        // Comprobar que el usuario esté activo.
        if ((int) $usuario->id_estatus !== 1) {
            return response()->json([
                'message' => 'El usuario se encuentra inactivo.',
            ], 403);
        }

        // Obtener el rol registrado en la tabla usuarios.
        $rolUsuario = (int) $usuario->id_rol;

        // Convertir los roles permitidos a números enteros.
        $rolesPermitidos = array_map('intval', $roles);

        // Comprobar que el usuario tenga autorización.
        if (!in_array($rolUsuario, $rolesPermitidos, true)) {
            return response()->json([
                'message' => 'No tienes permisos para realizar esta acción.',
            ], 403);
        }

        // Permitir continuar cuando el rol está autorizado.
        return $next($request);
    }
}