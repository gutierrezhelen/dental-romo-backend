<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\RecuperarContrasenaMail;
use App\Models\Usuario;
use App\Models\Acceso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;

class RecuperarContrasenaController extends Controller
{
    /**
     * SOLICITAR RECUPERACIÓN DE CONTRASEÑA
     */
    public function solicitar(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'correo' => ['required', 'email', 'max:255'],
        ], [
            'correo.required' => 'El correo electrónico es obligatorio.',
            'correo.email' => 'Ingresa un correo electrónico válido.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Verifica el correo electrónico ingresado.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $correo = mb_strtolower(trim($request->correo));

        // Buscar al usuario mediante su correo.
        $usuario = Usuario::whereRaw(
            'LOWER(correo) = ?',
            [$correo]
        )
        ->where('id_estatus', 1)
        ->first();

        // Respuesta genérica para proteger la información de las cuentas.
        $respuesta = [
            'message' => 'Si el correo está registrado, recibirás instrucciones para recuperar tu contraseña.',
        ];

        if (!$usuario || !$usuario->id_acceso) {
            return response()->json($respuesta, 200);
        }

        // Obtener el acceso relacionado con el usuario.
        $acceso = Acceso::where('id_acceso', $usuario->id_acceso)
            ->where('id_estatus', 1)
            ->first();

        if (!$acceso) {
            return response()->json($respuesta, 200);
        }

        try {

            // Generar un token aleatorio.
            $token = Str::random(64);

            // Guardar el token cifrado.
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $correo],
                [
                    'token' => Hash::make($token),
                    'created_at' => now(),
                ]
            );

            // Detectar automáticamente si la petición viene de local o de producción.
            $origen = $request->headers->get('origin') ?? $request->headers->get('referer', '');

            $frontendBase = str_contains($origen, 'centroodontologicodentalromo.cloud')
                ? config('app.frontend_url_prod', 'https://centroodontologicodentalromo.cloud')
                : config('app.frontend_url', 'http://localhost:5173');

            // Crear el enlace para el frontend.
            $url = rtrim($frontendBase, '/');

            $url .= '/restablecer-contrasena?token='
                . urlencode($token)
                . '&email=' . urlencode($correo);

            // Enviar el correo.
            Mail::to($correo)->send(
                new RecuperarContrasenaMail($url)
            );

            return response()->json($respuesta, 200);

        } catch (\Throwable $e) {

            report($e);

            // Eliminar el token si no se pudo enviar el correo.
            DB::table('password_reset_tokens')
                ->where('email', $correo)
                ->delete();

            // Mantener una respuesta genérica para proteger las cuentas.
            return response()->json($respuesta, 200);
        }
    }

    /**
     * RESTABLECER CONTRASEÑA
     */
    public function restablecer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'correo' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
            'contrasena' => [
                'required',
                'string',
                'min:8',
                'max:255',
                'confirmed',
            ],
        ], [
            'correo.required' => 'El correo electrónico es obligatorio.',
            'correo.email' => 'Ingresa un correo válido.',
            'token.required' => 'El enlace de recuperación no es válido.',
            'contrasena.required' => 'La nueva contraseña es obligatoria.',
            'contrasena.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'contrasena.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Verifica los datos ingresados.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $correo = mb_strtolower(trim($request->correo));

        try {

            $resultado = DB::transaction(function () use (
                $correo,
                $request
            ) {

                // Bloquear el registro para evitar reutilizar el token simultáneamente.
                $registro = DB::table('password_reset_tokens')
                    ->where('email', $correo)
                    ->lockForUpdate()
                    ->first();

                if (!$registro) {
                    return 'token_inexistente';
                }

                // Comprobar el vencimiento del enlace.
                if (
                    !$registro->created_at ||
                    Carbon::parse($registro->created_at)
                        ->addMinutes(60)
                        ->isPast()
                ) {
                    DB::table('password_reset_tokens')
                        ->where('email', $correo)
                        ->delete();

                    return 'token_vencido';
                }

                // Comprobar que el token coincida.
                if (!Hash::check($request->token, $registro->token)) {
                    return 'token_invalido';
                }

                // Buscar al usuario activo.
                $usuario = Usuario::whereRaw(
                    'LOWER(correo) = ?',
                    [$correo]
                )
                ->where('id_estatus', 1)
                ->first();

                if (!$usuario || !$usuario->id_acceso) {
                    return 'usuario_inexistente';
                }

                // Buscar su cuenta de acceso activa.
                $acceso = Acceso::where(
                    'id_acceso',
                    $usuario->id_acceso
                )
                ->where('id_estatus', 1)
                ->lockForUpdate()
                ->first();

                if (!$acceso) {
                    return 'acceso_inexistente';
                }

                // Actualizar la contraseña utilizando Hash.
                $acceso->contrasena = Hash::make(
                    $request->contrasena
                );

                $acceso->save();

                // Invalidar las sesiones anteriores del usuario.
                $acceso->tokens()->delete();

                // Eliminar el token de recuperación utilizado.
                DB::table('password_reset_tokens')
                    ->where('email', $correo)
                    ->delete();

                return 'correcto';
            });

            if ($resultado !== 'correcto') {

                $mensajes = [
                    'token_inexistente' => 'El enlace no existe o ya fue utilizado.',
                    'token_vencido' => 'El enlace ha vencido. Solicita uno nuevo.',
                    'token_invalido' => 'El enlace de recuperación no es válido.',
                    'usuario_inexistente' => 'No se encontró una cuenta activa relacionada con este correo.',
                    'acceso_inexistente' => 'La cuenta de acceso no está disponible.',
                ];

                return response()->json([
                    'message' => $mensajes[$resultado]
                        ?? 'No fue posible restablecer la contraseña.',
                ], 422);
            }

            return response()->json([
                'message' => 'Tu contraseña se actualizó correctamente. Ya puedes iniciar sesión.',
            ], 200);

        } catch (\Throwable $e) {

            report($e);

            return response()->json([
                'message' => 'Ocurrió un error al actualizar la contraseña. Inténtalo nuevamente.',
            ], 500);
        }
    }
}
