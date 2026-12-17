<?php

namespace App\Filament\Resources\Expenditures\Pages;

use App\Domain\Assets\ExpenditureService;
use App\Filament\Resources\Expenditures\ExpenditureResource;
use App\Filament\Support\Pages\EditRequest;
use App\Models\Expenditure;
use Illuminate\Database\Eloquent\Model;

class EditExpenditure extends EditRequest
{
    protected static string $resource = ExpenditureResource::class;

    /**
     * @param  Expenditure  $record
     */
    protected function change(Model $record, array $data, ?string $attachment): Model
    {
        return app(ExpenditureService::class)->update($record, $data, $attachment);
    }
}
