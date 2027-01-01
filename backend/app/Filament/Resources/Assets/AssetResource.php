<?php

namespace App\Filament\Resources\Assets;

use App\Enums\AccountType;
use App\Enums\AssetStatus;
use App\Enums\Module;
use App\Filament\Resources\Assets\Pages\CreateAsset;
use App\Filament\Resources\Assets\Pages\EditAsset;
use App\Filament\Resources\Assets\Pages\ListAssets;
use App\Filament\Resources\Assets\Pages\ViewAsset;
use App\Filament\Support\MoneyColumn;
use App\Models\Account;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetCategory;
use App\Models\CostCenter;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class AssetResource extends Resource
{
    /**
     * Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
     */
    public static function canAccess(): bool
    {
        return Module::Assets->enabled() && parent::canAccess();
    }

    protected static ?string $model = Asset::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Aset';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'assets';

    protected static ?string $modelLabel = 'aset';

    protected static ?string $pluralModelLabel = 'Daftar Aset';

    public static function getRecordTitle(?Model $record): string
    {
        /** @var Asset|null $record */
        return $record ? $record->code.' '.$record->name : 'Aset';
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = Asset::query()->where('status', AssetStatus::PendingReceipt->value)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Menunggu diterima';
    }

    public static function form(Schema $schema): Schema
    {
        $locked = fn (?Asset $record): bool => $record !== null;

        return $schema->components([
            Section::make('Data aset')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')->label('Nama aset')->required()->maxLength(255),
                    Select::make('asset_category_id')
                        ->label('Kategori')
                        ->options(fn (): array => AssetCategory::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                        ->required()
                        ->disabled($locked),
                    TextInput::make('serial_no')->label('Nomor seri')->maxLength(255),
                    DatePicker::make('acquired_on')->label('Tanggal perolehan')->native(false)->required(fn (?Asset $record): bool => $record === null)->disabled($locked),
                    TextInput::make('cost')->label('Harga perolehan')->integer()->minValue(1)->prefix('Rp')->required()->disabled($locked),
                    TextInput::make('residual')->label('Nilai sisa')->integer()->minValue(0)->default(0)->prefix('Rp')->disabled($locked),
                    Select::make('cost_center_id')->label('Pusat biaya')->options(fn (): array => CostCenter::options())->searchable(),
                    Select::make('branch_id')->label('Cabang')->relationship('branch', 'name')->preload(),
                    Select::make('area_id')->label('Area / pos')->relationship('area', 'name')->searchable()->preload(),
                    Select::make('funded_from')
                        ->label('Dibayar dari (opsional)')
                        ->options(fn (): array => Account::postableOptions(AccountType::Asset) + Account::postableOptions(AccountType::Liability) + Account::postableOptions(AccountType::Equity))
                        ->searchable()
                        ->visibleOn('create')
                        ->dehydrated()
                        ->helperText('Pilih akun bila perolehan perlu dijurnal (Dr aset / Cr akun ini). Kosongkan untuk aset lama yang sudah termasuk saldo awal.'),
                    Textarea::make('notes')->label('Catatan')->rows(2)->columnSpanFull(),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Aset')
                ->columns(4)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('code')->label('Kode')->fontFamily('mono'),
                    TextEntry::make('name')->label('Nama'),
                    TextEntry::make('category.name')->label('Kategori'),
                    TextEntry::make('status')->label('Status')->badge(),
                    TextEntry::make('serial_no')->label('Nomor seri')->placeholder('-'),
                    TextEntry::make('acquired_on')->label('Diperoleh')->date('d M Y')->placeholder('Belum diterima'),
                    TextEntry::make('holder.name')->label('Dipegang')->placeholder('-'),
                    TextEntry::make('location')->label('Lokasi')
                        ->state(fn (Asset $record): string => collect([$record->branch?->name, $record->area?->name])->filter()->implode(' / ') ?: '-'),
                    MoneyColumn::entry('cost', 'Harga perolehan'),
                    TextEntry::make('accumulated')->label('Akumulasi penyusutan')->state(fn (Asset $record): string => Money::format($record->accumulatedDepreciation())),
                    TextEntry::make('book_value')->label('Nilai buku')->state(fn (Asset $record): string => Money::format($record->bookValue())),
                    TextEntry::make('method')->label('Penyusutan')
                        ->state(fn (Asset $record): string => $record->category->method->label().($record->category->useful_life_months > 0 ? ', '.$record->category->useful_life_months.' bulan' : '')),
                    TextEntry::make('costCenter.name')->label('Pusat biaya')->placeholder('-'),
                    TextEntry::make('expenditure_id')->label('Dari pengajuan')->placeholder('-')
                        ->formatStateUsing(fn (Asset $record): string => '#'.$record->expenditure_id.' '.($record->expenditure?->category?->name ?? '')),
                    TextEntry::make('notes')->label('Catatan')->placeholder('-')->columnSpan(2),
                ]),
            Section::make('Riwayat serah terima')
                ->columnSpanFull()
                ->visible(fn (Asset $record): bool => $record->assignments->isNotEmpty())
                ->schema([
                    RepeatableEntry::make('assignments')
                        ->hiddenLabel()
                        ->table([
                            RepeatableEntry\TableColumn::make('Pegawai'),
                            RepeatableEntry\TableColumn::make('Diserahkan'),
                            RepeatableEntry\TableColumn::make('Konfirmasi pegawai'),
                            RepeatableEntry\TableColumn::make('Dikembalikan'),
                        ])
                        ->schema([
                            TextEntry::make('employee.name'),
                            TextEntry::make('assigned_at')->dateTime('d M Y H:i'),
                            TextEntry::make('confirmed_at')
                                ->state(fn (AssetAssignment $record): string => $record->confirmed_at?->format('d M Y H:i') ?? 'Belum')
                                ->badge()
                                ->color(fn (AssetAssignment $record): string => $record->confirmed_at ? 'success' : 'warning'),
                            TextEntry::make('returned_at')->dateTime('d M Y H:i')->placeholder('-'),
                        ]),
                ]),
            Section::make('Penyusutan')
                ->columnSpanFull()
                ->collapsed()
                ->visible(fn (Asset $record): bool => $record->depreciations->isNotEmpty())
                ->schema([
                    RepeatableEntry::make('depreciations')
                        ->hiddenLabel()
                        ->table([
                            RepeatableEntry\TableColumn::make('Bulan'),
                            RepeatableEntry\TableColumn::make('Nominal')->alignEnd(),
                            RepeatableEntry\TableColumn::make('Jurnal'),
                        ])
                        ->schema([
                            TextEntry::make('period'),
                            TextEntry::make('amount')->formatStateUsing(fn (int $state): string => Money::format($state))->alignEnd(),
                            TextEntry::make('journal.number')->placeholder('-'),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category', 'holder', 'depreciations']))
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable()->sortable()->fontFamily('mono'),
                TextColumn::make('name')->label('Nama')->searchable()->description(fn (Asset $record): ?string => $record->serial_no),
                TextColumn::make('category.name')->label('Kategori')->wrap(),
                TextColumn::make('holder.name')->label('Dipegang')->placeholder('-'),
                TextColumn::make('status')->label('Status')->badge(),
                MoneyColumn::make('cost', 'Harga perolehan'),
                TextColumn::make('book_value')->label('Nilai buku')->alignEnd()->state(fn (Asset $record): string => Money::format($record->bookValue())),
            ])
            ->defaultSort('code', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Status')->options(AssetStatus::options())->multiple(),
                SelectFilter::make('asset_category_id')->label('Kategori')->relationship('category', 'name'),
            ])
            ->recordActions([ViewAction::make()])
            ->toolbarActions([
                BulkAction::make('labels')
                    ->label('Cetak label QR')
                    ->icon(Heroicon::OutlinedQrCode)
                    ->action(fn (Collection $records) => redirect()->route('assets.labels', ['ids' => $records->pluck('id')->implode(',')])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAssets::route('/'),
            'create' => CreateAsset::route('/create'),
            'view' => ViewAsset::route('/{record}'),
            'edit' => EditAsset::route('/{record}/edit'),
        ];
    }
}
