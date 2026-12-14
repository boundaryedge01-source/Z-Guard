<?php

namespace App\Console\Commands;

use App\Models\Owner;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('zguard:mfa-reset
    {tenant : Kode perusahaan (mis. zeta), atau "owner" untuk akun panel pemilik}
    {email : Email akun panel}')]
#[Description('Matikan 2FA sebuah akun panel (mis. HP hilang); saat login berikutnya ia wajib memasang ulang')]
class ResetMfaCommand extends Command
{
    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $scope = (string) $this->argument('tenant');

        if ($scope === 'owner') {
            $owner = Owner::query()->where('email', $email)->first();
            if ($owner === null) {
                $this->components->error("Akun pemilik dengan email [{$email}] tidak ada.");

                return self::FAILURE;
            }

            $owner->resetTwoFactor();
            $this->components->info("2FA akun pemilik [{$email}] sudah dimatikan. Pasang ulang saat login berikutnya.");

            return self::SUCCESS;
        }

        $tenant = Tenant::query()->find($scope);
        if ($tenant === null) {
            $this->components->error("Perusahaan [{$scope}] tidak ada. Lihat daftarnya: php artisan tenants:list");

            return self::FAILURE;
        }

        $found = $tenant->run(function () use ($email): bool {
            $user = User::query()->where('email', $email)->first();
            $user?->resetTwoFactor();

            return $user !== null;
        });

        if (! $found) {
            $this->components->error("Akun dengan email [{$email}] tidak ada di perusahaan [{$tenant->id}].");

            return self::FAILURE;
        }

        $this->components->info("2FA akun [{$email}] di perusahaan [{$tenant->id}] sudah dimatikan. Pasang ulang saat login berikutnya.");

        return self::SUCCESS;
    }
}
