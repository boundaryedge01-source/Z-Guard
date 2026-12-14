<?php

namespace App\Filament\Resources\AttendanceCorrections\Pages;

use App\Domain\Requests\AttendanceCorrectionService;
use App\Filament\Resources\AttendanceCorrections\AttendanceCorrectionResource;
use App\Filament\Support\Pages\EditRequest;
use App\Models\AttendanceCorrection;
use Illuminate\Database\Eloquent\Model;

class EditAttendanceCorrection extends EditRequest
{
    protected static string $resource = AttendanceCorrectionResource::class;

    /**
     * @param  AttendanceCorrection  $record
     */
    protected function change(Model $record, array $data, ?string $attachment): Model
    {
        return app(AttendanceCorrectionService::class)->update($record, $data, $attachment);
    }
}
