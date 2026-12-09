<?php

namespace App\Filament\Resources\Areas\Tables;

use App\Filament\Resources\Areas\AreaResource;
use App\Models\Area;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AreasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('client.name')
                    ->label('Klien')
                    ->placeholder('Internal')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Nama area')
                    ->description(fn (Area $record): ?string => $record->address)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('branch.name')
                    ->label('Cabang')
                    ->toggleable(),
                TextColumn::make('coordinates')
                    ->label('Koordinat')
                    ->state(fn (Area $record): string => sprintf('%.6f, %.6f', $record->latitude, $record->longitude))
                    ->url(fn (Area $record): ?string => AreaResource::mapUrl($record->latitude, $record->longitude), shouldOpenInNewTab: true)
                    ->color('primary')
                    ->fontFamily('mono'),
                TextColumn::make('radius_m')
                    ->label('Radius')
                    ->suffix(' m')
                    ->sortable(),
                TextColumn::make('employees_count')
                    ->label('Karyawan')
                    ->counts('employees')
                    ->badge()
                    ->sortable(),
                TextColumn::make('shifts.name')
                    ->label('Shift')
                    ->badge()
                    ->color('gray')
                    ->limitList(2)
                    ->placeholder('Semua shift')
                    ->toggleable(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('client_id')
                    ->label('Klien')
                    ->relationship('client', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('branch_id')
                    ->label('Cabang')
                    ->relationship('branch', 'name')
                    ->preload(),
            ])
            ->recordActions([
                Action::make('map')
                    ->label('Peta')
                    ->icon(Heroicon::OutlinedMap)
                    ->color('gray')
                    ->url(fn (Area $record): ?string => AreaResource::mapUrl($record->latitude, $record->longitude), shouldOpenInNewTab: true),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
