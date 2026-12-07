<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class MicrosoftAuthController extends Controller
{
    public function redirect()
    {
        $dominio = 'login.microsoftonline.com';
        $ruta = '/common/oauth2/v2.0/authorize';
        $permiso = 'graph.microsoft.com' . '/Mail.Send';

        $query = http_build_query([
            'client_id' => env('MICROSOFT_CLIENT_ID'),
            'response_type' => 'code',
            'redirect_uri' => env('MICROSOFT_REDIRECT_URI'),
            'response_mode' => 'query',
            'scope' => 'https://' . $permiso . ' offline_access',
        ]);

        return redirect('https://' . $dominio . $ruta . '?' . $query);
    }

    public function callback(Request $request)
    {
        if (!$request->has('code')) {
            return response()->json([
                'error' => 'No se recibió código de autorización',
                'detalle' => $request->all()
            ], 400);
        }

        $dominio = 'login.microsoftonline.com';
        $rutaToken = '/common/oauth2/v2.0/token';

        $response = Http::asForm()->post('https://' . $dominio . $rutaToken, [
            'client_id' => env('MICROSOFT_CLIENT_ID'),
            'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
            'code' => $request->code,
            'redirect_uri' => env('MICROSOFT_REDIRECT_URI'),
            'grant_type' => 'authorization_code',
        ]);

        return response()->json($response->json());
    }
}