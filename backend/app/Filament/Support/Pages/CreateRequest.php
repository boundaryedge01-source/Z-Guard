<?php

namespace App\Filament\Support\Pages;

use App\Filament\Support\DomainValidation;
use App\Models\Employee;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * HR membuat pengajuan atas nama pegawai; tetap melewati alur approval.
 */
abstract class CreateRequest extends CreateRecord
{
    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    abstract protected function submit(Employee $employee, array $data, ?string $attachment, User $user): Model;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $employee = Employee::query()->findOrFail($data['employee_id']);

        /** @var User $user */
        $user = auth()->user();

        return DomainValidation::run(fn (): Model => $this->submit($employee, $data, $data['attachment_path'] ?? null, $user));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Pengajuan dibuat dan diteruskan ke approver';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
