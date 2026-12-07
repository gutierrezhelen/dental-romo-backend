<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClienteController;
use App\Http\Controllers\Api\DoctoraController;
use App\Http\Controllers\Api\AdministracionPacientesController;
use App\Http\Controllers\Api\TratamientosController;
use App\Http\Controllers\Api\PagosController;
use App\Http\Controllers\Api\InventarioController;
use App\Http\Controllers\Api\UsuariosController;
use App\Http\Controllers\Api\ExpedientesController;
use App\Http\Controllers\Api\ConsentimientosController;
use App\Http\Controllers\Api\NotificacionesController;
use App\Http\Controllers\Api\PerfilDoctoraController;
use App\Http\Controllers\Api\RecuperarContrasenaController;

use App\Http\Controllers\Api\MicrosoftAuthController;
use App\Http\Controllers\Api\ContenidoWebController;
use App\Http\Controllers\Api\ServiciosWebController;


/*
|--------------------------------------------------------------------------
| RUTAS PÚBLICAS
|--------------------------------------------------------------------------
*/

// Inicio de sesión general.
Route::post('/login', [
    AuthController::class,
    'login'
])->middleware('throttle:5,1');

// Recuperación de contraseña.
Route::post('/recuperar-contrasena', [
    RecuperarContrasenaController::class,
    'solicitar'
])->middleware('throttle:3,10');

// Restablecer contraseña.
Route::post('/restablecer-contrasena', [
    RecuperarContrasenaController::class,
    'restablecer'
])->middleware('throttle:5,10');

// URL de retorno de Laravel.
Route::get('/auth/microsoft/redirect',
    [MicrosoftAuthController::class,
    'redirect'
]);

Route::get('/auth/microsoft/callback',
    [MicrosoftAuthController::class,
    'callback'
]);

// Registro de pacientes.
Route::post('/paciente/registro', [
    ClienteController::class,
    'registro'
]);

Route::post('/cliente/registro', [
    ClienteController::class,
    'registro'
]);


/*
|--------------------------------------------------------------------------
| CMS HOMEPORTAL - CONSULTA PÚBLICA
|--------------------------------------------------------------------------
*/

Route::get('/web/contenido', [
    ContenidoWebController::class,
    'index'
]);

// Servicios odontológicos visibles en la página pública.
Route::get('/web/servicios', [
    ServiciosWebController::class,
    'index'
]);


/*
|--------------------------------------------------------------------------
| RUTAS PROTEGIDAS CON SANCTUM
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {

    /*
    |--------------------------------------------------------------------------
    | CMS HOMEPORTAL - ADMINISTRACIÓN EXCLUSIVA DE LA DOCTORA
    |--------------------------------------------------------------------------
    */

    Route::middleware('doctora.web')->group(function () {

        // Administración exclusiva de los tratamientos publicados en el sitio.
        Route::get('/web/servicios/admin', [
            ServiciosWebController::class,
            'administrar'
        ]);

        Route::post('/web/servicios', [
            ServiciosWebController::class,
            'store'
        ]);

        Route::put('/web/servicios/{id}', [
            ServiciosWebController::class,
            'update'
        ]);

        Route::delete('/web/servicios/{id}', [
            ServiciosWebController::class,
            'destroy'
        ]);

        // Consulta administrativa: incluye apartados visibles y ocultos.
        Route::get('/web/contenido/admin', [
            ContenidoWebController::class,
            'administrar'
        ]);

        Route::put('/web/contenido/{clave}', [
            ContenidoWebController::class,
            'actualizar'
        ]);

        Route::post('/web/contenido/{clave}/imagen', [
            ContenidoWebController::class,
            'subirImagen'
        ]);

        // Guardado conjunto del carrusel de Instalaciones y sus descripciones.
        Route::post('/web/contenido/instalaciones/guardar', [
            ContenidoWebController::class,
            'guardarCarruselInstalaciones'
        ]);

        // Rutas anteriores conservadas por compatibilidad con versiones previas del frontend.
        Route::post('/web/contenido/instalaciones/imagenes', [
            ContenidoWebController::class,
            'agregarImagenesInstalaciones'
        ]);

        Route::put('/web/contenido/instalaciones/imagenes/{id}', [
            ContenidoWebController::class,
            'reemplazarImagenInstalaciones'
        ]);

        Route::delete('/web/contenido/instalaciones/imagenes/{id}', [
            ContenidoWebController::class,
            'eliminarImagenInstalaciones'
        ]);

        // Carrusel Hero: máximo cuatro imágenes, solo administrable por la doctora.
        Route::post('/web/contenido/hero/imagenes', [
            ContenidoWebController::class,
            'agregarImagenesHero'
        ]);

        Route::put('/web/contenido/hero/imagenes', [
            ContenidoWebController::class,
            'reemplazarTodasImagenesHero'
        ]);

        Route::put('/web/contenido/hero/imagenes/{id}', [
            ContenidoWebController::class,
            'reemplazarImagenHero'
        ]);

        Route::delete('/web/contenido/hero/imagenes/{id}', [
            ContenidoWebController::class,
            'eliminarImagenHero'
        ]);

        Route::delete('/web/contenido/hero/imagenes', [
            ContenidoWebController::class,
            'eliminarTodasImagenesHero'
        ]);

        // Carrusel independiente de Nosotros: hasta cuatro fotografías.
        Route::post('/web/contenido/nosotros/imagenes', [
            ContenidoWebController::class,
            'agregarImagenesNosotros'
        ]);

        Route::put('/web/contenido/nosotros/imagenes/{id}', [
            ContenidoWebController::class,
            'reemplazarImagenNosotros'
        ]);

        Route::delete('/web/contenido/nosotros/imagenes/{id}', [
            ContenidoWebController::class,
            'eliminarImagenNosotros'
        ]);

    });


    /*
    |--------------------------------------------------------------------------
    | AUTENTICACIÓN
    |--------------------------------------------------------------------------
    */

    Route::post('/logout', [
        AuthController::class,
        'logout'
    ]);


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DEL CLIENTE / PACIENTE
    |--------------------------------------------------------------------------
    */

    Route::get('/cliente/mi-perfil', [
        ClienteController::class,
        'miPerfil'
    ])->middleware('role:3');

    Route::get('/cliente/mis-citas', [
        ClienteController::class,
        'misCitas'
    ])->middleware('role:3');

    Route::get('/cliente/historial-consultas', [
        ClienteController::class,
        'historialConsultas'
    ])->middleware('role:3');

    Route::post('/cliente/agendar-cita', [
        ClienteController::class,
        'agendarCita'
    ])->middleware('role:3');

    // Rutas alternativas conservadas.
    Route::get('/mi-perfil', [
        ClienteController::class,
        'miPerfil'
    ])->middleware('role:3');

    Route::get('/mis-citas', [
        ClienteController::class,
        'misCitas'
    ])->middleware('role:3');

    Route::get('/historial-consultas', [
        ClienteController::class,
        'historialConsultas'
    ])->middleware('role:3');


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE CITAS DE LA DOCTORA
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/citas', [
        DoctoraController::class,
        'listarCitas'
    ])->middleware('role:1,2');

    // Consulta de dentistas activos.
    Route::get('/doctora/citas/dentistas', [
        DoctoraController::class,
        'listarDentistasActivos'
    ])->middleware('role:1,2');

    Route::post('/doctora/citas', [
        DoctoraController::class,
        'crearCita'
    ])->middleware('role:1,2');

    Route::put('/doctora/citas/{id}', [
        DoctoraController::class,
        'actualizarCita'
    ])->middleware('role:1,2');


    /*
    |--------------------------------------------------------------------------
    | ADMINISTRACIÓN DE PACIENTES
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/pacientes', [
        AdministracionPacientesController::class,
        'index'
    ])->middleware('role:1,2');

    Route::post('/doctora/pacientes', [
        AdministracionPacientesController::class,
        'store'
    ])->middleware('role:1,2');

    Route::put('/doctora/pacientes/{id}', [
        AdministracionPacientesController::class,
        'update'
    ])->middleware('role:1,2');

    Route::patch('/doctora/pacientes/{id}/desactivar', [
        AdministracionPacientesController::class,
        'desactivar'
    ])->middleware('role:1,2');

    Route::patch('/doctora/pacientes/{id}/activar', [
        AdministracionPacientesController::class,
        'activar'
    ])->middleware('role:1,2');

    Route::delete('/doctora/pacientes/{id}', [
        AdministracionPacientesController::class,
        'destroy'
    ])->middleware('role:1');


    /*
    |--------------------------------------------------------------------------
    | EXPEDIENTE CLÍNICO Y NOTAS
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/pacientes/{id}/expediente', [
        ExpedientesController::class,
        'obtenerExpediente'
    ])->middleware('role:1,2');

    Route::post('/doctora/pacientes/{id}/notas', [
        ExpedientesController::class,
        'agregarNotaPaciente'
    ])->middleware('role:1,2');


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE CONSENTIMIENTOS
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/pacientes/{id}/consentimientos', [
        ConsentimientosController::class,
        'index'
    ])->middleware('role:1,2');

    Route::get('/doctora/pacientes/{id}/consentimientos/tratamientos', [
        ConsentimientosController::class,
        'tratamientosPaciente'
    ])->middleware('role:1,2');

    Route::post('/doctora/pacientes/{id}/consentimientos', [
        ConsentimientosController::class,
        'store'
    ])->middleware('role:1,2');


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE PAGOS
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/pagos', [
        PagosController::class,
        'index'
    ])->middleware('role:1');

    Route::get('/doctora/pagos/opciones', [
        PagosController::class,
        'opciones'
    ])->middleware('role:1');

    Route::post('/doctora/pagos', [
        PagosController::class,
        'store'
    ])->middleware('role:1');

    Route::put('/doctora/pagos/{id}', [
        PagosController::class,
        'update'
    ])->middleware('role:1');


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE INVENTARIO
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/inventario', [
        InventarioController::class,
        'index'
    ])->middleware('role:1,2');

    Route::get('/doctora/inventario/opciones', [
        InventarioController::class,
        'opciones'
    ])->middleware('role:1,2');

    Route::post('/doctora/productos', [
        InventarioController::class,
        'storeProducto'
    ])->middleware('role:1');

    Route::put('/doctora/productos/{id}', [
        InventarioController::class,
        'updateProducto'
    ])->middleware('role:1');

    Route::get('/doctora/movimientos-inventario', [
        InventarioController::class,
        'movimientos'
    ])->middleware('role:1,2');

    Route::post('/doctora/movimientos-inventario', [
        InventarioController::class,
        'storeMovimiento'
    ])->middleware('role:1');


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE TRATAMIENTOS
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/tratamientos', [
        TratamientosController::class,
        'index'
    ])->middleware('role:1,2');

    Route::post('/doctora/tratamientos', [
        TratamientosController::class,
        'store'
    ])->middleware('role:1');

    Route::put('/doctora/tratamientos/{id}', [
        TratamientosController::class,
        'update'
    ])->middleware('role:1');

    Route::get('/doctora/tratamientos/pacientes', [
        TratamientosController::class,
        'pacientes'
    ])->middleware('role:1,2');

    Route::get('/doctora/tratamientos/citas', [
        TratamientosController::class,
        'citas'
    ])->middleware('role:1,2');


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE USUARIOS Y PERSONAL MÉDICO
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/usuarios', [
        UsuariosController::class,
        'index'
    ])->middleware('role:1');

    Route::get('/doctora/usuarios/opciones', [
        UsuariosController::class,
        'opciones'
    ])->middleware('role:1');

    Route::post('/doctora/usuarios', [
        UsuariosController::class,
        'store'
    ])->middleware('role:1');

    Route::put('/doctora/usuarios/{id}', [
        UsuariosController::class,
        'update'
    ])->middleware('role:1');


    /*
    |--------------------------------------------------------------------------
    | PERSONAL MÉDICO
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/personal-medico', [
        UsuariosController::class,
        'personalMedico'
    ])->middleware('role:1');

    Route::get('/doctora/personal-medico/opciones', [
        UsuariosController::class,
        'opcionesPersonalMedico'
    ])->middleware('role:1');

    Route::post('/doctora/personal-medico', [
        UsuariosController::class,
        'storePersonalMedico'
    ])->middleware('role:1');

    Route::put('/doctora/personal-medico/{id}', [
        UsuariosController::class,
        'updatePersonalMedico'
    ])->middleware('role:1');


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE NOTIFICACIONES DE LA DOCTORA
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/notificaciones', [
        NotificacionesController::class,
        'index'
    ])->middleware('role:1');

    Route::get('/doctora/notificaciones/opciones', [
        NotificacionesController::class,
        'opciones'
    ])->middleware('role:1');

    Route::post('/doctora/notificaciones', [
        NotificacionesController::class,
        'store'
    ])->middleware('role:1');

    Route::put('/doctora/notificaciones/{id}', [
        NotificacionesController::class,
        'update'
    ])->middleware('role:1');

    Route::delete('/doctora/notificaciones/{id}', [
        NotificacionesController::class,
        'destroy'
    ])->middleware('role:1');

    // Marcar notificación como leída.
    Route::patch('/doctora/notificaciones/{id}/leida', [
        NotificacionesController::class,
        'marcarLeida'
    ])->middleware('role:1');

    // Archivar notificación.
    Route::patch('/doctora/notificaciones/{id}/archivar', [
        NotificacionesController::class,
        'archivar'
    ])->middleware('role:1');

    // Desarchivar notificación.
    Route::patch('/doctora/notificaciones/{id}/desarchivar', [
        NotificacionesController::class,
        'desarchivar'
    ])->middleware('role:1');


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE NOTIFICACIONES DE SECRETARÍA
    |--------------------------------------------------------------------------
    */

    // Consultar notificaciones para Secretaría.
    Route::get('/secretaria/notificaciones', [
        NotificacionesController::class,
        'indexSecretaria'
    ])->middleware('role:2');

    // Marcar notificación como leída para Secretaría.
    Route::patch('/secretaria/notificaciones/{id}/leida', [
        NotificacionesController::class,
        'marcarLeidaSecretaria'
    ])->middleware('role:2');


    /*
    |--------------------------------------------------------------------------
    | MI PERFIL DE LA DOCTORA
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/perfil', [
        PerfilDoctoraController::class,
        'show'
    ])->middleware('role:1,2');

    Route::put('/doctora/perfil', [
        PerfilDoctoraController::class,
        'update'
    ])->middleware('role:1,2');

});
