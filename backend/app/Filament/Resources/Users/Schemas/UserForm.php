<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Filament\Resources\Users\UserResource;
use App\Models\Employee;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Akun')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('Email (login web admin)')
                            ->email()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->required(fn (Get $get): bool => Role::query()
                                ->whereKey($get('roles') ?? [])
                                ->whereIn('name', User::PANEL_ROLES)
                                ->exists())
                            ->helperText('Wajib untuk akun yang login ke web admin.'),
                        TextInput::make('nip')
                            ->label('NIP (login aplikasi)')
                            ->maxLength(30)
                            ->unique(ignoreRecord: true),
                        Select::make('employee_id')
                            ->label('Terhubung ke pegawai')
                            ->relationship('employee', 'name', fn (Builder $query): Builder => $query->where('is_active', true))
                            ->getOptionLabelFromRecordUsing(fn (Employee $record): string => "{$record->nip} - {$record->name}")
                            ->searchable(['nip', 'name'])
                            ->unique(ignoreRecord: true)
                            ->helperText('Wajib untuk Supervisor: menentukan tim yang bisa dilihat.'),
                        TextInput::make('password')
                            ->label('Password')
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'Kosongkan bila tidak diubah.' : null),
                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true)
                            ->inline(false),
                    ]),
                Section::make('Hak akses')
                    ->columnSpanFull()
                    ->schema([
                        Select::make('roles')
                            ->label('Role')
                            ->relationship(
                                'roles',
                                'name',
                                fn (Builder $query): Builder => auth()->user()?->hasRole(User::ROLE_SUPERADMIN)
                                    ? $query
                                    : $query->where('name', '!=', User::ROLE_SUPERADMIN),
                            )
                            ->getOptionLabelFromRecordUsing(fn (Role $record): string => UserResource::ROLE_LABELS[$record->name] ?? $record->name)
                            ->multiple()
                            ->preload()
                            ->live()
                            ->helperText('Admin HR: master data, pegawai, absensi. Admin Payroll: lihat pegawai & absensi. Supervisor: lihat tim sendiri.'),
                    ]),
            ]);
    }
}
