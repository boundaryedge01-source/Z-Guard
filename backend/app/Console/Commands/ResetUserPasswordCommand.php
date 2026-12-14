<?php

namespace App\Console\Commands;

use App\Domain\Audit\AuditLogger;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('zguard:reset-password
    {tenant : Kode perusahaan (mis. zeta)}
    {email : Email akun web admin di perusahaan itu}
    {--password= : Password baru; kosong = dibuat acak}')]
#[Description('Atur ulang password akun web admin sebuah perusahaan (mis. superadmin yang lupa password)')]
class ResetUserPasswordCommand extends Command
{
    public function handle(): int
    {
        $tenant = Tenant::query()->find($this->argument('tenant'));
        if ($tenant === null) {
            $this->components->error("Perusahaan [{$this->argument('tenant')}] tidak ada. Lihat daftarnya: php artisan tenants:list");

            return self::FAILURE;
        }

        $password = $this->option('password') ?: Str::password(12, symbols: false);
        if (mb_strlen($password) < 8) {
            $this->components->error('Password minimal 8 karakter.');

            return self::FAILURE;
        }

        $email = (string) $this->argument('email');
        $found = $tenant->run(function () use ($email, $password): bool {
            $user = User::query()->where('email', $email)->first();
            if ($user === null) {
                return false;
            }

            $user->forceFill(['password' => $password, 'is_active' => true])->save();
            app(AuditLogger::class)->record('user.password_reset', $user, ['by' => 'console']);

            return true;
        });

        if (! $found) {
            $this->components->error("Akun dengan email [{$email}] tidak ada di perusahaan [{$tenant->id}].");

            return self::FAILURE;
        }

        $this->components->info("Password akun [{$email}] di perusahaan [{$tenant->id}] sudah diganti.");
        $this->components->twoColumnDetail('Password baru', $password);

        return self::SUCCESS;
    }
}
