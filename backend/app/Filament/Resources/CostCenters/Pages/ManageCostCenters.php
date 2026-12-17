<?php

namespace App\Filament\Resources\CostCenters\Pages;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Models\CostCenter;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageCostCenters extends ManageRecords
{
    protected static string $resource = CostCenterResource::class;

    protected ?string $subheading = 'Biaya gaji dibebankan ke klien tempat area penugasan pegawai, selain itu ke divisinya. Laba rugi bisa difilter per pusat biaya.';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')
                ->label('Sinkronkan dari master data')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn (): bool => CostCenterResource::canCreate())
                ->action(function (): void {
                    $count = CostCenter::syncFromMasterData();
                    Notification::make()->title("{$count} pusat biaya disinkronkan dari klien, area, dan divisi")->success()->send();
                }),
        ];
    }
}
