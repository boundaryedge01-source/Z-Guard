<?php

namespace App\Console\Commands;

use App\Models\Owner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('zguard:owner-create {email} {--name=Pemilik} {--password= : Kosong = dibuat acak}')]
#[Description('Buat atau perbarui akun pemilik SaaS untuk panel /owner')]
class CreateOwnerCommand extends Command
{
    public function handle(): int
    {
        $password = $this->option('password') ?: Str::password(12, symbols: false);

        Owner::query()->updateOrCreate(
            ['email' => $this->argument('email')],
            ['name' => $this->option('name'), 'password' => $password, 'is_active' => true],
        );

        $this->components->info('Akun pemilik siap. Login di /owner pada domain pusat.');
        $this->components->twoColumnDetail('Email', $this->argument('email'));
        $this->components->twoColumnDetail('Password', $password);

        return self::SUCCESS;
    }
}
