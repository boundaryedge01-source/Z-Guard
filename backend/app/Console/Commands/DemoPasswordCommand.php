<?php

namespace App\Console\Commands;

use App\Domain\Audit\AuditLogger;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

#[Signature('zguard:demo-password
    {tenant : Kode perusahaan yang berisi data contoh}
    {--password= : Password baru untuk semua akun pegawai contoh (minimal 12 karakter)}')]
#[Description('Ganti password akun pegawai contoh (NIP A0100, A0225, dst.) agar tidak memakai password bawaan "password"')]
class DemoPasswordCommand extends Command
{
    public function handle(): int
    {
        $tenant = Tenant::query()->find($this->argument('tenant'));
        if ($tenant === null) {
            $this->components->error("Perusahaan '{$this->argument('tenant')}' tidak ditemukan.");

            return self::FAILURE;
        }

        $password = (string) $this->option('password');
        if (mb_strlen($password) < 12) {
            $this->components->error('Password pegawai contoh minimal 12 karakter.');

            return self::FAILURE;
        }

        // Hanya akun yang belum memakai password ini yang diubah, supaya deploy berikutnya tidak mengeluarkan
        // aplikasi yang sedang login. Akun yang diubah kehilangan token aplikasinya (wajib login ulang).
        $changed = $tenant->run(function () use ($password): int {
            $changed = 0;
            foreach (User::query()->whereIn('nip', DemoSeeder::ACCOUNT_NIPS)->get() as $user) {
                if (Hash::check($password, $user->password)) {
                    continue;
                }

                $user->forceFill(['password' => $password])->save();
                $user->tokens()->delete();
                app(AuditLogger::class)->record('user.password_reset', $user, ['by' => 'console', 'reason' => 'demo']);
                $changed++;
            }

            return $changed;
        });

        $this->components->info("Password pegawai contoh di perusahaan '{$tenant->id}': {$changed} akun diganti.");

        return self::SUCCESS;
    }
}
