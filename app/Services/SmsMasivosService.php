<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SmsMasivosService
{
    /**
     * Enviar un SMS mediante SMS Masivos.
     */
    public function enviar(string $telefono, string $mensaje): array
    {
        $apiKey = config('services.smsmasivos.api_key');
        $baseUrl = config('services.smsmasivos.base_url');

        if (empty($apiKey)) {
            throw new RuntimeException(
                'No se encontró la API Key de SMS Masivos.'
            );
        }

        $numero = preg_replace('/\D/', '', $telefono);

        if (strlen($numero) === 12 && str_starts_with($numero, '52')) {
            $numero = substr($numero, 2);
        }

        if (strlen($numero) !== 10) {
            throw new RuntimeException(
                'El teléfono debe contener 10 dígitos.'
            );
        }

        if (empty(trim($mensaje))) {
            throw new RuntimeException(
                'El mensaje SMS no puede estar vacío.'
            );
        }

        // Validar longitud máxima del SMS.
        if (mb_strlen($mensaje, 'UTF-8') > 160) {
            throw new RuntimeException(
                'El mensaje SMS supera los 160 caracteres permitidos.'
            );
        }

        $respuesta = Http::withHeaders([
            'apikey' => $apiKey,
        ])
            ->acceptJson()
            ->timeout(20)
            ->post(rtrim($baseUrl, '/') . '/sms/send', [
                'numbers' => $numero,
                'message' => $mensaje,
                'country_code' => '52',
                'sandbox' => (int) config('services.smsmasivos.sandbox', 1),
                'channel' => 1,
                'flash' => 0,
            ]);

        $respuesta->throw();

        $datos = $respuesta->json();

        if (!($datos['success'] ?? false)) {
            throw new RuntimeException(
                $datos['message'] ?? 'No se pudo procesar el SMS.'
            );
        }

        return $datos;
    }

    /**
     * Enviar notificación al paciente y a la doctora.
     */
    public function notificarCita(
        ?string $telefonoPaciente,
        string $mensajePaciente,
        string $mensajeDoctora
    ): void {
        $destinatarios = [
            'paciente' => $telefonoPaciente,
            'doctora' => config('services.smsmasivos.telefono_doctora'),
        ];

        foreach ($destinatarios as $tipo => $telefono) {

            if (empty($telefono)) {
                continue;
            }

            $mensaje = $tipo === 'paciente'
                ? $mensajePaciente
                : $mensajeDoctora;

            try {
                $this->enviar($telefono, $mensaje);

            } catch (\Throwable $e) {

                Log::error('Error al enviar SMS de Dental Romo', [
                    'destinatario' => $tipo,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
