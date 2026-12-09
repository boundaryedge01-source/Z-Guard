<?php

namespace App\Filament\Owner\Resources\Tenants\Tables;

use App\Models\Tenant;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class TenantsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('domains'))
            ->columns([
                TextColumn::make('name')
                    ->label('Perusahaan')
                    ->description(fn (Tenant $record): string => $record->id)
                    ->searchable(['name', 'id'])
                    ->sortable(),
                TextColumn::make('domains.domain')
                    ->label('Domain')
                    ->badge()
                    ->color('gray'),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
                TextColumn::make('subscription_ends_at')
                    ->label('Sewa berakhir')
                    ->date('d M Y')
                    ->sortable()
                    ->placeholder('Tanpa batas')
                    ->color(fn (Tenant $record): ?string => $record->subscription_ends_at?->isBefore(now()->addDays(30)) ? 'danger' : null),
                TextColumn::make('max_employees')
                    ->label('Kuota pegawai')
                    ->placeholder('Tanpa batas'),
                TextColumn::make('created_at')
                    ->label('Terdaftar')
                    ->date('d M Y')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                TernaryFilter::make('is_active')->label('Aktif'),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Buka')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (Tenant $record): ?string => $record->adminUrl())
                    ->openUrlInNewTab(),
                Action::make('toggleActive')
                    ->label(fn (Tenant $record): string => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                    ->icon(fn (Tenant $record): Heroicon => $record->is_active ? Heroicon::OutlinedPauseCircle : Heroicon::OutlinedPlayCircle)
                    ->color(fn (Tenant $record): string => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->modalDescription(fn (Tenant $record): string => $record->is_active
                        ? 'Web admin dan aplikasi perusahaan ini tidak bisa dipakai sampai diaktifkan lagi. Data tetap tersimpan.'
                        : 'Perusahaan ini bisa memakai web admin dan aplikasi lagi.')
                    ->action(function (Tenant $record): void {
                        $record->update(['is_active' => ! $record->is_active]);

                        Notification::make()
                            ->title($record->is_active ? 'Perusahaan diaktifkan' : 'Perusahaan dinonaktifkan')
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
            ]);
    }
}
