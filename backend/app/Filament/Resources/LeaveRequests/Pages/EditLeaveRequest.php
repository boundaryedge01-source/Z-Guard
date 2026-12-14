<?php

namespace App\Filament\Resources\LeaveRequests\Pages;

use App\Domain\Leave\LeaveRequestService;
use App\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Filament\Support\Pages\EditRequest;
use App\Models\LeaveRequest;
use Illuminate\Database\Eloquent\Model;

class EditLeaveRequest extends EditRequest
{
    protected static string $resource = LeaveRequestResource::class;

    /**
     * @param  LeaveRequest  $record
     */
    protected function change(Model $record, array $data, ?string $attachment): Model
    {
        return app(LeaveRequestService::class)->update($record, $data, $attachment);
    }
}
