<?php

namespace App\Filament\Resources\ExpenditureCategories\Pages;

use App\Filament\Resources\ExpenditureCategories\ExpenditureCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageExpenditureCategories extends ManageRecords
{
    protected static string $resource = ExpenditureCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
