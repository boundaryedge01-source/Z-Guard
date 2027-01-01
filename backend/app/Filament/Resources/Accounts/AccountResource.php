<?php

namespace App\Filament\Resources\Accounts;

use App\Enums\AccountType;
use App\Enums\Module;
use App\Filament\Resources\Accounts\Pages\ManageAccounts;
use App\Models\Account;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use RuntimeException;
use UnitEnum;

class AccountResource extends Resource
{
    /**
     * Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
     */
    public static function canAccess(): bool
    {
        return Module::Finance->enabled() && parent::canAccess();
    }

    protected static ?string $model = Account::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static string|UnitEnum|null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'accounts';

    protected static ?string $modelLabel = 'akun';

    protected static ?string $pluralModelLabel = 'Bagan Akun';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        $isSystem = fn (?Account $record): bool => $record?->system_key !== null;

        return $schema
            ->columns(2)
            ->components([
                TextInput::make('code')
                    ->label('Kode akun')
                    ->required()
                    ->maxLength(20)
                    ->alphaDash()
                    ->unique(ignoreRecord: true)
                    ->helperText('Mis. 6110. Akun diurutkan berdasarkan kode.'),
                TextInput::make('name')->label('Nama akun')->required()->maxLength(255),
                Select::make('type')
                    ->label('Tipe')
                    ->options(AccountType::options())
                    ->required()
                    ->disabled($isSystem),
                Select::make('parent_id')
                    ->label('Akun induk')
                    ->relationship('parent', 'name', fn ($query) => $query->where('is_postable', false)->orderBy('code'))
                    ->getOptionLabelFromRecordUsing(fn (Account $record): string => $record->label())
                    ->searchable()
                    ->preload(),
                Toggle::make('is_postable')
                    ->label('Bisa diposting')
                    ->helperText('Matikan untuk akun induk/judul kelompok.')
                    ->default(true)
                    ->disabled($isSystem),
                Toggle::make('is_active')->label('Aktif')->default(true)->disabled($isSystem),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable()->sortable()->fontFamily('mono'),
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->formatStateUsing(fn (Account $record): string => ($record->parent_id !== null ? '— ' : '').$record->name)
                    ->weight(fn (Account $record): ?string => $record->is_postable ? null : 'bold')
                    ->description(fn (Account $record): ?string => $record->system_key !== null ? 'Akun sistem (posting otomatis)' : null),
                TextColumn::make('type')->label('Tipe')->badge(),
                TextColumn::make('normal_balance')->label('Saldo normal')->formatStateUsing(fn (string $state): string => ucfirst($state)),
                IconColumn::make('is_postable')->label('Bisa diposting')->boolean(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->defaultSort('code')
            ->paginated(false)
            ->filters([
                SelectFilter::make('type')->label('Tipe')->options(AccountType::options()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->hidden(fn (Account $record): bool => $record->system_key !== null)
                    ->using(function (Account $record): bool {
                        try {
                            return (bool) $record->delete();
                        } catch (RuntimeException $exception) {
                            Notification::make()->title('Tidak bisa dihapus')->body($exception->getMessage())->danger()->send();

                            return false;
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAccounts::route('/'),
        ];
    }
}
