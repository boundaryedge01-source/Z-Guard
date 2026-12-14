<?php

namespace App\Filament\Resources\Resignations\Pages;

use App\Domain\Requests\ResignationService;
use App\Filament\Resources\Resignations\ResignationResource;
use App\Filament\Support\Pages\CreateRequest;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CreateResignation extends CreateRequest
{
    protected static string $resource = ResignationResource::class;

    /**
     * HR boleh mencatat resign yang hari kerja terakhirnya sudah lewat.
     */
    protected function submit(Employee $employee, array $data, ?string $attachment, User $user): Model
    {
        return app(ResignationService::class)->create($employee, $data, $attachment, $user, allowPastDate: true);
    }
}
