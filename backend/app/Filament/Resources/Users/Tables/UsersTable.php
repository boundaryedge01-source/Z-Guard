<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->description(fn (User $record): ?string => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable(),
                TextColumn::make('nip')
                    ->label('NIP')
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label('Role')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => UserResource::ROLE_LABELS[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        User::ROLE_SUPERADMIN => 'danger',
                        User::ROLE_PEGAWAI => 'gray',
                        default => 'primary',
                    }),
                TextColumn::make('last_login_at')
                    ->label('Login terakhir')
                    ->since()
                    ->placeholder('Belum pernah')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('account_type')
                    ->label('Jenis akun')
                    ->options([
                        'panel' => 'Akun web admin',
                        'mobile' => 'Hanya aplikasi pegawai',
                    ])
                    ->default('panel')
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'panel' => $query->role(User::PANEL_ROLES),
                        'mobile' => $query->withoutRole(User::PANEL_ROLES),
                        default => $query,
                    }),
                SelectFilter::make('roles')
                    ->label('Role')
                    ->relationship('roles', 'name')
                    ->getOptionLabelFromRecordUsing(fn ($record): string => UserResource::ROLE_LABELS[$record->name] ?? $record->name)
                    ->preload(),
                TernaryFilter::make('is_active')
                    ->label('Aktif'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->hidden(fn (User $record): bool => $record->is(auth()->user())),
            ]);
    }
}
