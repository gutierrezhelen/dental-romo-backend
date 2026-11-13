<?php

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => [
        'https://centroodontologicodentalromo.cloud',
        'https://www.centroodontologicodentalromo.cloud',
        'http://localhost:5173',
        'http://localhost:3000',
        'http://127.0.0.1:5173',
    ],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // La aplicación utiliza tokens Bearer de Sanctum; se conserva la
    // compatibilidad de credenciales por si se habilita autenticación SPA.
    'supports_credentials' => true,

];
