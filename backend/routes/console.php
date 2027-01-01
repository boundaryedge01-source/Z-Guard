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

// Ronde patroli yang jamnya lewat ditandai sebagian/terlewat (daftar patroli juga memperbaruinya saat dibuka).
Schedule::command('tenants:run zguard:close-patrols')
    ->hourlyAt(5)
    ->withoutOverlapping()
    ->onOneServer();

// Periksa keutuhan rantai log audit semua perusahaan; hasil gagal dicatat sebagai log kritis.
Schedule::command('zguard:audit-verify')
    ->dailyAt('01:30')
    ->withoutOverlapping()
    ->onOneServer();

// Penyusutan aset bulan sebelumnya diposting otomatis tiap tanggal 1.
Schedule::command('tenants:run zguard:depreciate')
    ->monthlyOn(1, '02:15')
    ->withoutOverlapping()
    ->onOneServer();
