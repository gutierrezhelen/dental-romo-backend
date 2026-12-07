<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DoctoraWeb
{
    public function handle(Request $request, Closure $next): Response
    {
        // Verificar que el usuario esté autenticado
        if (!$request->user()) {
            return response()->json([
                'message' => 'No tienes autorización para acceder.'
            ], 401);
        }

        // Obtener el usuario autenticado
        $usuario = $request->user()->usuario;

        // Verificar que exista el usuario asociado
        if (!$usuario) {
            return response()->json([
                'message' => 'No se encontró el usuario.'
            ], 403);
        }

        // Verificar que sea la doctora (rol 1)
        if ((int) $usuario->id_rol !== 1) {
            return response()->json([
                'message' => 'Acceso exclusivo para la doctora.'
            ], 403);
        }

        // Permitir continuar si cumple las condiciones
        return $next($request);
    }
}