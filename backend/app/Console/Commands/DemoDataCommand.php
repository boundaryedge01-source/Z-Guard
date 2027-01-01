<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\Tenant;
use Database\Seeders\DemoBusinessSeeder;
use Database\Seeders\DemoExtrasSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('zguard:demo-data {tenant : Kode perusahaan yang diisi data contoh} {--lengkapi : Hanya tambahkan data peragaan yang belum ada ke perusahaan peragaan yang sudah terisi}')]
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

        if ($this->option('lengkapi')) {
            return $this->completeDemo($tenant);
        }

        // Pengaman: data contoh tidak boleh tercampur dengan data pegawai sungguhan.
        if ($tenant->run(fn (): bool => Employee::query()->exists())) {
            $this->components->error("Perusahaan '{$tenant->id}' sudah berisi data pegawai. Data contoh hanya untuk perusahaan baru (demo).");

            return self::FAILURE;
        }

        $tenant->run(function (): void {
            foreach ([DemoSeeder::class, DemoBusinessSeeder::class, DemoExtrasSeeder::class] as $seeder) {
                $this->laravel->make($seeder)->setContainer($this->laravel)->__invoke();
            }
        });

        $this->focusModules($tenant);
        $this->components->info("Data contoh terisi di perusahaan '{$tenant->id}'.");
        $this->components->twoColumnDetail('Login aplikasi pegawai', 'NIP A0225 (anggota) atau A0100 (Danru/atasan), password: password (ganti: php artisan zguard:demo-password)');

        return self::SUCCESS;
    }

    /**
     * Lengkapi perusahaan yang sudah berisi data peragaan (misalnya setelah versi baru menambah menu).
     * Hanya untuk perusahaan yang semua akun peragaannya ada, supaya data sungguhan tidak tercampur.
     */
    private function completeDemo(Tenant $tenant): int
    {
        $isDemo = $tenant->run(fn (): bool => Employee::query()->whereIn('nip', DemoSeeder::ACCOUNT_NIPS)->count() === count(DemoSeeder::ACCOUNT_NIPS));
        if (! $isDemo) {
            $this->components->error("Perusahaan '{$tenant->id}' bukan perusahaan peragaan; tidak ada yang ditambahkan.");

            return self::FAILURE;
        }

        $tenant->run(fn () => $this->laravel->make(DemoExtrasSeeder::class)->setContainer($this->laravel)->__invoke());
        $this->focusModules($tenant);
        $this->components->info("Data peragaan perusahaan '{$tenant->id}' sudah lengkap.");

        return self::SUCCESS;
    }

    /**
     * Perusahaan peragaan yang belum pernah diatur modulnya ditampilkan fokus: absensi, patroli, dan laporan pos.
     * Modul opsional bisa dinyalakan lagi dari panel pemilik; pilihan yang sudah tersimpan tidak diubah.
     */
    private function focusModules(Tenant $tenant): void
    {
        if ($tenant->modules === null) {
            $tenant->update(['modules' => []]);
        }
    }
}
