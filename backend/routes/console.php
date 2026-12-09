<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Tugas terjadwal dijalankan untuk setiap perusahaan (tenant) lewat tenants:run.
| Di server, container "scheduler" menjalankan `php artisan schedule:work`.
*/
Schedule::command('tenants:run zguard:apply-resignations')
    ->dailyAt('00:15')
    ->withoutOverlapping()
    ->onOneServer();
