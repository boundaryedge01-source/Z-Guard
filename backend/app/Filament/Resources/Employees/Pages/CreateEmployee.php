<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Domain\Employees\EmployeeAccountService;
use App\Domain\Tenancy\EmployeeQuota;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Employee;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateEmployee extends CreateRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function beforeCreate(): void
    {
        $quota = app(EmployeeQuota::class);

        if ($quota->isFull()) {
            Notification::make()
                ->title('Kuota pegawai penuh')
                ->body($quota->message())
                ->danger()
                ->persistent()
                ->send();

            $this->halt();
        }
    }

    protected function afterCreate(): void
    {
        /** @var Employee $employee */
        $employee = $this->record;
        $account = app(EmployeeAccountService::class)->sync($employee, $this->data['initial_password'] ?? null);

        Notification::make()
            ->title('Akun aplikasi dibuat')
            ->body("Login: {$employee->nip} / {$account['password']}")
            ->success()
            ->persistent()
            ->send();
    }

    protected function getCreatedNotification(): ?Notification
    {
        return null;
    }
}
