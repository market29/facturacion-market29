<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Primer día hábil de cada mes: reporte y planilla por Telegram (el comando decide el día y no repite)
Schedule::command('reportes:avisar')->hourlyAt(0)->between('8:00', '18:00');
