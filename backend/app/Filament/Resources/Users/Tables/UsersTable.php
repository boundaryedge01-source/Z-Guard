<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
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
                ActionGroup::make([
                    Action::make('unlinkGoogle')
                        ->label('Lepas akun Google')
                        ->icon(Heroicon::OutlinedLinkSlash)
                        ->requiresConfirmation()
                        ->modalHeading('Lepas akun Google?')
                        ->modalDescription('Pengguna tidak bisa lagi masuk dengan tombol Lanjutkan dengan Google sampai menyambungkannya lagi dari Profil.')
                        ->modalSubmitActionLabel('Lepas')
                        ->visible(fn (User $record): bool => $record->hasGoogleLinked())
                        ->action(function (User $record): void {
                            $record->unlinkGoogle();
                            Notification::make()->success()->title('Akun Google dilepas.')->send();
                        }),
                    Action::make('resetTwoFactor')
                        ->label('Reset 2FA')
                        ->icon(Heroicon::OutlinedKey)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Reset 2FA pengguna ini?')
                        ->modalDescription('Pakai bila HP pengguna hilang atau diganti. Saat masuk berikutnya, pengguna memasang 2FA lagi.')
                        ->modalSubmitActionLabel('Reset 2FA')
                        ->visible(fn (User $record): bool => $record->hasTwoFactorEnabled() && ! $record->is(auth()->user()))
                        ->action(function (User $record): void {
                            $record->resetTwoFactor();
                            $record->tokens()->delete();
                            Notification::make()->success()->title('2FA direset. Pengguna perlu masuk ulang di aplikasi.')->send();
                        }),
                ])->label('Keamanan')->icon(Heroicon::OutlinedShieldCheck),
                DeleteAction::make()
                    ->hidden(fn (User $record): bool => $record->is(auth()->user())),
            ]);
    }
}
