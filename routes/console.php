
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Recordatorios automáticos de citas
|--------------------------------------------------------------------------
|
| Revisar cada minuto si existen citas que necesiten
| un recordatorio SMS de 24 o 2 horas.
|
*/

Schedule::command('citas:enviar-recordatorios')
    ->everyMinute()
    ->withoutOverlapping();
