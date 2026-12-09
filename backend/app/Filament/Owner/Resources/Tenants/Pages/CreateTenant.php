<?php

namespace App\Filament\Owner\Resources\Tenants\Pages;

use App\Domain\Tenancy\TenantProvisioner;
use App\Filament\Owner\Resources\Tenants\TenantResource;
use App\Models\Tenant;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateTenant extends CreateRecord
{
    protected static string $resource = TenantResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * Membuat database tenant, menjalankan migrasi & data awal, lalu akun superadmin pertama.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(TenantProvisioner::class)->create(
            Arr::except($data, ['subdomain', 'admin_name', 'admin_email', 'admin_password']),
            [$data['subdomain']],
            ['name' => $data['admin_name'], 'email' => $data['admin_email'], 'password' => $data['admin_password']],
        );
    }

    protected function getCreatedNotification(): ?Notification
    {
        /** @var Tenant $tenant */
        $tenant = $this->record;

        return Notification::make()
            ->title('Perusahaan terdaftar')
            ->body("Web admin: {$tenant->adminUrl()} — login dengan email superadmin yang tadi diisi.")
            ->success()
            ->persistent();
    }
}
