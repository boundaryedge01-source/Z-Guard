<?php

namespace App\Filament\Resources\OvertimeRequests\Pages;

use App\Domain\Overtime\OvertimeRequestService;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Filament\Support\Pages\EditRequest;
use App\Models\OvertimeRequest;
use Illuminate\Database\Eloquent\Model;

class EditOvertimeRequest extends EditRequest
{
    protected static string $resource = OvertimeRequestResource::class;

    /**
     * Form memakai jam saja; tanggal diambil dari tanggal lembur.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var OvertimeRequest $record */
        $record = $this->getRecord();

        $data['start_time'] = $record->start_at->format('H:i');
        $data['end_time'] = $record->end_at->format('H:i');

        return $data;
    }

    /**
     * @param  OvertimeRequest  $record
     */
    protected function change(Model $record, array $data, ?string $attachment): Model
    {
        return app(OvertimeRequestService::class)->update($record, $data, $attachment);
    }
}
