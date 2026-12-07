
<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | Configuración de servicios externos utilizados por Dental Romo.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
|--------------------------------------------------------------------------
| SMS MASIVOS
|--------------------------------------------------------------------------
|
| Credenciales para el envío de SMS desde Dental Romo.
|
*/

'smsmasivos' => [
    'api_key' => env('SMSMASIVOS_API_KEY'),
    'base_url' => env('SMSMASIVOS_BASE_URL', 'https://api.smsmasivos.com.mx'),
    'telefono_doctora' => env('SMS_DOCTORA_TELEFONO'),
    'sandbox' => env('SMS_SANDBOX', 1),
],

];
