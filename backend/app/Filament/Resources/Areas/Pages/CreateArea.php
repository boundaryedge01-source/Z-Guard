<?php

namespace App\Filament\Resources\Areas\Pages;

use App\Filament\Resources\Areas\AreaResource;
use App\Filament\Resources\Areas\Schemas\AreaForm;
use App\Models\Area;
use Filament\Resources\Pages\CreateRecord;

class CreateArea extends CreateRecord
{
    protected static string $resource = AreaResource::class;

    protected function afterCreate(): void
    {
        /** @var Area $record */
        $record = $this->getRecord();
        AreaForm::syncSchedule($record, $this->data['shift_schedule'] ?? []);
    }
}
