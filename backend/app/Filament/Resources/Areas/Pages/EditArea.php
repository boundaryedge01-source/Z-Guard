<?php

namespace App\Filament\Resources\Areas\Pages;

use App\Filament\Resources\Areas\AreaResource;
use App\Filament\Resources\Areas\Schemas\AreaForm;
use App\Models\Area;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditArea extends EditRecord
{
    protected static string $resource = AreaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Area $record */
        $record = $this->getRecord();
        $data['shift_schedule'] = AreaForm::scheduleOf($record);

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var Area $record */
        $record = $this->getRecord();
        AreaForm::syncSchedule($record, $this->data['shift_schedule'] ?? []);
    }
}
