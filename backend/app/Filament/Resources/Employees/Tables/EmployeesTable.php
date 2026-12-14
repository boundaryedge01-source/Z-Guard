<?php

namespace App\Filament\Resources\Employees\Tables;

use App\Domain\Employees\EmployeeAccountService;
use App\Enums\EmploymentStatus;
use App\Models\Employee;
use App\Support\Avatar;
use App\Support\Crypto\EncryptedFiles;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EmployeesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('photo_path')
                    ->label('')
                    ->state(fn (Employee $record): ?string => app(EncryptedFiles::class)->temporaryUrl($record->photo_path))
                    ->circular()
                    ->defaultImageUrl(fn (Employee $record): string => Avatar::initials($record->name)),
                TextColumn::make('nip')
                    ->label('NIP')
                    // NIK dan no. HP terenkripsi: dicari persis lewat blind index.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        fn (Builder $query): Builder => $query
                            ->where('nip', 'like', "%{$search}%")
                            ->orWhere('nik_hash', (new Employee)->blindIndexFor('nik', $search) ?? '-')
                            ->orWhere('phone_hash', (new Employee)->blindIndexFor('phone', $search) ?? '-'),
                    ))
                    ->sortable()
                    ->fontFamily('mono'),
                TextColumn::make('name')
                    ->label('Nama')
                    ->description(fn (Employee $record): ?string => $record->position?->name)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('department.code')
                    ->label('Dept.')
                    ->badge()
                    ->color('gray')
                    ->tooltip(fn (Employee $record): ?string => $record->department?->name),
                TextColumn::make('area.name')
                    ->label('Area')
                    ->description(fn (Employee $record): ?string => $record->area?->client?->name)
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('supervisor.name')
                    ->label('Atasan')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('employment_status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('contract_end')
                    ->label('Akhir kontrak')
                    ->date('d M Y')
                    ->sortable()
                    ->placeholder('-')
                    ->color(fn (Employee $record): ?string => $record->contract_end?->isBefore(now()->addDays(30)) ? 'danger' : null)
                    ->toggleable(),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->defaultSort('nip')
            ->filters([
                SelectFilter::make('department_id')
                    ->label('Departemen')
                    ->relationship('department', 'name')
                    ->preload(),
                SelectFilter::make('position_id')
                    ->label('Jabatan')
                    ->relationship('position', 'name')
                    ->preload(),
                SelectFilter::make('area_id')
                    ->label('Area')
                    ->relationship('area', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('employment_status')
                    ->label('Status kepegawaian')
                    ->options(EmploymentStatus::class),
                TernaryFilter::make('is_active')
                    ->label('Aktif')
                    ->default(true),
                TrashedFilter::make()
                    ->label('Data terhapus'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('resetPassword')
                    ->label('Reset password')
                    ->icon(Heroicon::OutlinedKey)
                    ->color('warning')
                    ->visible(fn (Employee $record): bool => auth()->user()->can('update', $record))
                    ->modalDescription('Pegawai akan keluar dari aplikasi di semua perangkat dan harus login dengan password baru.')
                    ->schema([
                        TextInput::make('password')
                            ->label('Password baru')
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->helperText('Kosongkan untuk membuat password acak.'),
                    ])
                    ->action(function (Employee $record, array $data, EmployeeAccountService $accounts): void {
                        $password = $accounts->resetPassword($record, $data['password'] ?? null);

                        Notification::make()
                            ->title("Password {$record->name} direset")
                            ->body("Login: {$record->nip} / {$password}")
                            ->success()
                            ->persistent()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }
}
