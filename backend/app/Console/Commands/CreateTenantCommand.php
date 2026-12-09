<?php

namespace App\Console\Commands;

use App\Domain\Tenancy\TenantProvisioner;
use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Stancl\Tenancy\Database\Models\Domain;

#[Signature('zguard:tenant-create
    {id : Kode tenant, huruf kecil/angka (mis. acme)}
    {name : Nama perusahaan}
    {--domain=* : Subdomain atau domain sendiri; bawaan = kode tenant}
    {--admin-email= : Email superadmin pertama}
    {--admin-name=Superadmin : Nama superadmin pertama}
    {--admin-password= : Password superadmin; kosong = dibuat acak}')]
#[Description('Daftarkan perusahaan penyewa baru beserta database, domain, dan akun superadmin')]
class CreateTenantCommand extends Command
{
    public function handle(TenantProvisioner $provisioner): int
    {
        $domains = $this->option('domain') ?: [$this->argument('id')];
        $password = $this->option('admin-password') ?: Str::password(12, symbols: false);

        $validator = Validator::make([
            'id' => $this->argument('id'),
            'name' => $this->argument('name'),
            'domains' => $domains,
            'admin_email' => $this->option('admin-email'),
            'admin_password' => $password,
        ], [
            'id' => ['required', 'regex:'.TenantProvisioner::ID_PATTERN, Rule::unique(Tenant::class, 'id')],
            'name' => ['required', 'string', 'max:255'],
            'domains.*' => ['required', 'regex:'.TenantProvisioner::DOMAIN_PATTERN, 'distinct', Rule::unique(Domain::class, 'domain')],
            'admin_email' => ['required', 'email'],
            'admin_password' => ['required', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $tenant = $provisioner->create(
            ['id' => $this->argument('id'), 'name' => $this->argument('name')],
            $domains,
            ['name' => $this->option('admin-name'), 'email' => $this->option('admin-email'), 'password' => $password],
        );

        $this->components->info("Tenant [{$tenant->id}] siap: https://{$tenant->primaryHost()}/admin");
        $this->components->twoColumnDetail('Email superadmin', $this->option('admin-email'));
        $this->components->twoColumnDetail('Password superadmin', $password);

        return self::SUCCESS;
    }
}
