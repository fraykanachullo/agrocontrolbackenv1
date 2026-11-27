<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cada madrugada (hora de Perú) pasa a gratuito a quien se le venció el premium.
// En el servidor hace falta el cron de Laravel: * * * * * php artisan schedule:run
Schedule::command('suscripciones:vencer')->dailyAt('00:10')->timezone('America/Lima')->withoutOverlapping();
