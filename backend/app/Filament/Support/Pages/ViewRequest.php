<?php

namespace App\Filament\Support\Pages;

use App\Filament\Support\RequestActions;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * Detail pengajuan dengan aksi setujui/tolak untuk approver yang sedang giliran.
 */
abstract class ViewRequest extends ViewRecord
{
    protected function getHeaderActions(): array
    {
        return [
            RequestActions::approve(),
            RequestActions::reject(),
            RequestActions::print(),
            ActionGroup::make([
                EditAction::make(),
                RequestActions::cancel(),
            ]),
        ];
    }
}
