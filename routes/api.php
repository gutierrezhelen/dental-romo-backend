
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


/*
|--------------------------------------------------------------------------
| RUTAS PÚBLICAS
|--------------------------------------------------------------------------
*/

// Inicio de sesión general.
Route::post('/login', [
    AuthController::class,
    'login'
]);

// Recuperación de contraseña.
Route::post('/recuperar-contrasena', [
    RecuperarContrasenaController::class,
    'solicitar'
]);

// Restablecer contraseña.
Route::post('/restablecer-contrasena', [
    RecuperarContrasenaController::class,
    'restablecer'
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
| RUTAS PROTEGIDAS CON SANCTUM
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {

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
    ]);

    Route::get('/cliente/mis-citas', [
        ClienteController::class,
        'misCitas'
    ]);

    Route::get('/cliente/historial-consultas', [
        ClienteController::class,
        'historialConsultas'
    ]);

    Route::post('/cliente/agendar-cita', [
        ClienteController::class,
        'agendarCita'
    ]);

    // Rutas alternativas conservadas.

    Route::get('/mi-perfil', [
        ClienteController::class,
        'miPerfil'
    ]);

    Route::get('/mis-citas', [
        ClienteController::class,
        'misCitas'
    ]);

    Route::get('/historial-consultas', [
        ClienteController::class,
        'historialConsultas'
    ]);


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE CITAS DE LA DOCTORA
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/citas', [
        DoctoraController::class,
        'listarCitas'
    ]);

    Route::post('/doctora/citas', [
        DoctoraController::class,
        'crearCita'
    ]);

    Route::put('/doctora/citas/{id}', [
        DoctoraController::class,
        'actualizarCita'
    ]);


    /*
    |--------------------------------------------------------------------------
    | ADMINISTRACIÓN DE PACIENTES
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/pacientes', [
        AdministracionPacientesController::class,
        'index'
    ]);

    Route::post('/doctora/pacientes', [
        AdministracionPacientesController::class,
        'store'
    ]);

    Route::put('/doctora/pacientes/{id}', [
        AdministracionPacientesController::class,
        'update'
    ]);

    Route::patch('/doctora/pacientes/{id}/desactivar', [
        AdministracionPacientesController::class,
        'desactivar'
    ]);

    Route::patch('/doctora/pacientes/{id}/activar', [
        AdministracionPacientesController::class,
        'activar'
    ]);

    Route::delete('/doctora/pacientes/{id}', [
        AdministracionPacientesController::class,
        'destroy'
    ]);


    /*
    |--------------------------------------------------------------------------
    | EXPEDIENTE CLÍNICO Y NOTAS
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/pacientes/{id}/expediente', [
        ExpedientesController::class,
        'obtenerExpediente'
    ]);

    Route::post('/doctora/pacientes/{id}/notas', [
        ExpedientesController::class,
        'agregarNotaPaciente'
    ]);


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE CONSENTIMIENTOS
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/pacientes/{id}/consentimientos', [
        ConsentimientosController::class,
        'index'
    ]);

    Route::get('/doctora/pacientes/{id}/consentimientos/tratamientos', [
        ConsentimientosController::class,
        'tratamientosPaciente'
    ]);

    Route::post('/doctora/pacientes/{id}/consentimientos', [
        ConsentimientosController::class,
        'store'
    ]);


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE PAGOS
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/pagos', [
        PagosController::class,
        'index'
    ]);

    Route::get('/doctora/pagos/opciones', [
        PagosController::class,
        'opciones'
    ]);

    Route::post('/doctora/pagos', [
        PagosController::class,
        'store'
    ]);

    Route::put('/doctora/pagos/{id}', [
        PagosController::class,
        'update'
    ]);


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE INVENTARIO
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/inventario', [
        InventarioController::class,
        'index'
    ]);

    Route::get('/doctora/inventario/opciones', [
        InventarioController::class,
        'opciones'
    ]);

    Route::post('/doctora/productos', [
        InventarioController::class,
        'storeProducto'
    ]);

    Route::put('/doctora/productos/{id}', [
        InventarioController::class,
        'updateProducto'
    ]);

    Route::get('/doctora/movimientos-inventario', [
        InventarioController::class,
        'movimientos'
    ]);

    Route::post('/doctora/movimientos-inventario', [
        InventarioController::class,
        'storeMovimiento'
    ]);


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE TRATAMIENTOS
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/tratamientos', [
        TratamientosController::class,
        'index'
    ]);

    Route::post('/doctora/tratamientos', [
        TratamientosController::class,
        'store'
    ]);

    Route::put('/doctora/tratamientos/{id}', [
        TratamientosController::class,
        'update'
    ]);

    Route::get('/doctora/tratamientos/pacientes', [
        TratamientosController::class,
        'pacientes'
    ]);

    Route::get('/doctora/tratamientos/citas', [
        TratamientosController::class,
        'citas'
    ]);


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE USUARIOS Y PERSONAL MÉDICO
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/usuarios', [
        UsuariosController::class,
        'index'
    ]);

    Route::get('/doctora/usuarios/opciones', [
        UsuariosController::class,
        'opciones'
    ]);

    Route::post('/doctora/usuarios', [
        UsuariosController::class,
        'store'
    ]);

    Route::put('/doctora/usuarios/{id}', [
        UsuariosController::class,
        'update'
    ]);


    /*
    |--------------------------------------------------------------------------
    | PERSONAL MÉDICO
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/personal-medico', [
        UsuariosController::class,
        'personalMedico'
    ]);

    Route::get('/doctora/personal-medico/opciones', [
        UsuariosController::class,
        'opcionesPersonalMedico'
    ]);

    Route::post('/doctora/personal-medico', [
        UsuariosController::class,
        'storePersonalMedico'
    ]);

    Route::put('/doctora/personal-medico/{id}', [
        UsuariosController::class,
        'updatePersonalMedico'
    ]);


    /*
    |--------------------------------------------------------------------------
    | MÓDULO DE NOTIFICACIONES
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/notificaciones', [
        NotificacionesController::class,
        'index'
    ]);

    Route::get('/doctora/notificaciones/opciones', [
        NotificacionesController::class,
        'opciones'
    ]);

    Route::post('/doctora/notificaciones', [
        NotificacionesController::class,
        'store'
    ]);

    Route::put('/doctora/notificaciones/{id}', [
        NotificacionesController::class,
        'update'
    ]);

    Route::delete('/doctora/notificaciones/{id}', [
        NotificacionesController::class,
        'destroy'
    ]);


    /*
    |--------------------------------------------------------------------------
    | MI PERFIL DE LA DOCTORA
    |--------------------------------------------------------------------------
    */

    Route::get('/doctora/perfil', [
        PerfilDoctoraController::class,
        'show'
    ]);

    Route::put('/doctora/perfil', [
        PerfilDoctoraController::class,
        'update'
    ]);

});
