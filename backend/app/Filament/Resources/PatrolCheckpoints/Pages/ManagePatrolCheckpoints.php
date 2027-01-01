<?php

namespace App\Filament\Resources\PatrolCheckpoints\Pages;

use App\Filament\Resources\PatrolCheckpoints\PatrolCheckpointResource;
use App\Models\Area;
use App\Models\PatrolCheckpoint;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManagePatrolCheckpoints extends ManageRecords
{
    protected static string $resource = PatrolCheckpointResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('printArea')
                ->label('Cetak QR per area')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn (): bool => PatrolCheckpoint::query()->where('is_active', true)->exists())
                ->schema([
                    Select::make('area')
                        ->label('Area')
                        ->options(fn (): array => Area::query()->whereHas('checkpoints', fn ($query) => $query->where('is_active', true))
                            ->orderBy('name')->pluck('name', 'id')->all())
                        ->placeholder('Semua area')
                        ->helperText('Satu halaman A4 per titik aktif.'),
                ])
                ->modalSubmitActionLabel('Unduh PDF')
                ->action(fn (array $data, Action $action) => $action->redirect(route('patrol.qr', array_filter(['area' => $data['area'] ?? null])))),
            CreateAction::make()->label('Tambah titik'),
        ];
    }
}
