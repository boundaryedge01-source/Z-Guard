<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'akun';

    protected static ?string $pluralModelLabel = 'Admin & Akun';

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Label role dalam bahasa Indonesia.
     *
     * @var array<string, string>
     */
    public const ROLE_LABELS = [
        User::ROLE_SUPERADMIN => 'Superadmin',
        User::ROLE_ADMIN_HR => 'Admin HR',
        User::ROLE_ADMIN_PAYROLL => 'Admin Payroll',
        User::ROLE_FINANCE => 'Keuangan',
        User::ROLE_SUPERVISOR => 'Supervisor / Atasan',
        User::ROLE_PEGAWAI => 'Pegawai (aplikasi)',
    ];

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
