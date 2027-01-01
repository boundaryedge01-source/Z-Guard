<?php

namespace App\Domain\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use Throwable;

/**
 * Mendaftarkan perusahaan penyewa baru: database sendiri (migrasi + data awal), domain, dan akun superadmin pertama.
 */
class TenantProvisioner
{
    /**
     * Pola id tenant: huruf kecil/angka, dipakai sebagai nama database & folder penyimpanan.
     */
    public const ID_PATTERN = '/^[a-z][a-z0-9]{1,29}$/';

    /**
     * Pola subdomain atau domain sendiri (mis. "acme" atau "hr.acme.co.id").
     */
    public const DOMAIN_PATTERN = '/^(?=.{1,253}$)[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/';

    /**
     * @param  array{id: string, name: string, is_active?: bool, subscription_ends_at?: mixed, max_employees?: int|null, brand_name?: string|null, primary_color?: string|null, logo_path?: string|null, modules?: list<string>}  $attributes
     * @param  list<string>  $domains
     * @param  array{name: string, email: string, password: string}  $admin
     */
    public function create(array $attributes, array $domains, array $admin): Tenant
    {
        // Perusahaan baru dimulai fokus: absensi, patroli, dan laporan pos; modul opsional dinyalakan dari panel pemilik.
        $tenant = Tenant::create($attributes + ['modules' => []]);

        try {
            foreach ($domains as $domain) {
                $tenant->domains()->create(['domain' => strtolower(trim($domain))]);
            }

            $tenant->run(function () use ($admin): void {
                $user = User::query()->create([
                    'name' => $admin['name'],
                    'email' => $admin['email'],
                    'password' => $admin['password'],
                ]);
                $user->assignRole(User::ROLE_SUPERADMIN);
            });
        } catch (Throwable $exception) {
            $tenant->delete();

            throw $exception;
        }

        return $tenant->load('domains');
    }
}
