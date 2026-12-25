<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\Tenant;
use Database\Seeders\DemoBusinessSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('zguard:demo-data {tenant : Kode perusahaan yang diisi data contoh}')]
#[Description('Isi perusahaan BARU dengan data contoh lengkap untuk presentasi (pegawai, absensi, pengajuan, gaji, keuangan, aset)')]
class DemoDataCommand extends Command
{
    public function handle(): int
    {
        $tenant = Tenant::query()->find($this->argument('tenant'));
        if ($tenant === null) {
            $this->components->error("Perusahaan '{$this->argument('tenant')}' tidak ditemukan.");

            return self::FAILURE;
        }

        // Pengaman: data contoh tidak boleh tercampur dengan data pegawai sungguhan.
        if ($tenant->run(fn (): bool => Employee::query()->exists())) {
            $this->components->error("Perusahaan '{$tenant->id}' sudah berisi data pegawai. Data contoh hanya untuk perusahaan baru (demo).");

            return self::FAILURE;
        }

        $tenant->run(function (): void {
            foreach ([DemoSeeder::class, DemoBusinessSeeder::class] as $seeder) {
                $this->laravel->make($seeder)->setContainer($this->laravel)->__invoke();
            }
        });

        $this->components->info("Data contoh terisi di perusahaan '{$tenant->id}'.");
        $this->components->twoColumnDetail('Login aplikasi pegawai', 'NIP A0225 (anggota) atau A0100 (Danru/atasan), password: password (ganti: php artisan zguard:demo-password)');

        return self::SUCCESS;
    }
}
