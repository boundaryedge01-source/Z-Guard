<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Domain\Employees\EmployeeAccountService;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Employee;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditEmployee extends EditRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    /**
     * Samakan NIP, nama, dan status akun login dengan data pegawai.
     */
    protected function afterSave(): void
    {
        /** @var Employee $employee */
        $employee = $this->record;
        app(EmployeeAccountService::class)->sync($employee);
    }
}
