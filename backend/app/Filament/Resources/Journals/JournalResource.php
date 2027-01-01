<?php

namespace App\Filament\Resources\Journals;

use App\Domain\Approvals\ApprovalService;
use App\Enums\JournalState;
use App\Enums\Module;
use App\Enums\RequestType;
use App\Filament\Resources\Journals\Pages\CreateJournal;
use App\Filament\Resources\Journals\Pages\ListJournals;
use App\Filament\Resources\Journals\Pages\ViewJournal;
use App\Filament\Support\MoneyColumn;
use App\Filament\Support\RequestForm;
use App\Filament\Support\RequestInfolist;
use App\Models\Account;
use App\Models\ApprovalStep;
use App\Models\CostCenter;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class JournalResource extends Resource
{
    protected static ?string $model = Journal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'journals';

    protected static ?string $modelLabel = 'jurnal';

    protected static ?string $pluralModelLabel = 'Jurnal';

    public static function getRecordTitle(?Model $record): string
    {
        /** @var Journal|null $record */
        return $record?->number ?? 'Jurnal manual (menunggu persetujuan)';
    }

    /**
     * Approver jurnal manual (mis. Direktur) boleh membuka jurnal yang ia proses dari kotak masuk,
     * tanpa melihat menu atau daftar jurnal. Izin per jurnal tetap diperiksa JournalPolicy.
     */
    public static function canAccess(): bool
    {
        // Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
        if (! Module::Finance->enabled()) {
            return false;
        }

        if (static::canViewAny()) {
            return true;
        }

        $user = auth()->user();

        return $user instanceof User && $user->is_active && ApprovalStep::query()
            ->where('approvable_type', (new Journal)->getMorphClass())
            ->where(fn ($query) => $query
                ->where('acted_by', $user->id)
                ->orWhereIn('id', app(ApprovalService::class)->pendingFor($user)->select('approval_steps.id')))
            ->exists();
    }

    public static function shouldRegisterNavigation(): bool
    {
        // Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
        if (! Module::Finance->enabled()) {
            return false;
        }

        return static::canViewAny();
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = Journal::query()->where('state', JournalState::Draft->value)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Jurnal manual')
                ->description('Untuk pendapatan klien, penyesuaian, dan transaksi lain yang tidak otomatis. Diposting setelah disetujui Keuangan lalu Direktur.')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    DatePicker::make('date')->label('Tanggal')->default(now())->required()->native(false)->displayFormat('d/m/Y'),
                    Textarea::make('description')->label('Keterangan')->required()->rows(2)->maxLength(500),
                    Repeater::make('lines')
                        ->label('Baris jurnal')
                        ->columnSpanFull()
                        ->minItems(2)
                        ->defaultItems(2)
                        ->reorderable(false)
                        ->live()
                        ->table([
                            Repeater\TableColumn::make('Akun')->width('32%'),
                            Repeater\TableColumn::make('Pusat biaya')->width('20%'),
                            Repeater\TableColumn::make('Debit'),
                            Repeater\TableColumn::make('Kredit'),
                            Repeater\TableColumn::make('Memo'),
                        ])
                        ->schema([
                            Select::make('account_id')->options(fn (): array => Account::postableOptions())->searchable()->required(),
                            Select::make('cost_center_id')->options(fn (): array => CostCenter::options())->searchable(),
                            TextInput::make('debit')->integer()->minValue(0)->prefix('Rp')->live(onBlur: true),
                            TextInput::make('credit')->integer()->minValue(0)->prefix('Rp')->live(onBlur: true),
                            TextInput::make('memo')->maxLength(150),
                        ]),
                    Text::make(function (Get $get): string {
                        $lines = collect($get('lines') ?? []);
                        $debit = (int) $lines->sum(fn (array $line): int => (int) ($line['debit'] ?? 0));
                        $credit = (int) $lines->sum(fn (array $line): int => (int) ($line['credit'] ?? 0));

                        return sprintf('Total debit %s · total kredit %s · %s', Money::format($debit), Money::format($credit),
                            $debit === $credit && $debit > 0 ? 'seimbang' : 'selisih '.Money::format(abs($debit - $credit)));
                    })->columnSpanFull(),
                    RequestForm::attachment(RequestType::Journal, 'Bukti transaksi (opsional). Foto atau PDF, maksimal 5 MB.'),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Jurnal')
                ->columns(4)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('number')->label('Nomor')->placeholder('Belum diposting'),
                    TextEntry::make('date')->label('Tanggal')->date('d M Y'),
                    TextEntry::make('state')->label('Status')->badge(),
                    TextEntry::make('source_type')->label('Sumber')->state(fn (Journal $record): string => $record->sourceLabel()),
                    TextEntry::make('description')->label('Keterangan')->columnSpan(2),
                    TextEntry::make('total')->label('Total')->state(fn (Journal $record): string => Money::format($record->totalDebit())),
                    TextEntry::make('posted_at')->label('Diposting')->dateTime('d M Y H:i')->placeholder('-')
                        ->helperText(fn (Journal $record): ?string => $record->poster?->name),
                    TextEntry::make('reversalOf.number')->label('Membalik jurnal')->visible(fn (Journal $record): bool => $record->reversal_of_id !== null),
                    TextEntry::make('reversal.number')->label('Dibatalkan oleh')->visible(fn (Journal $record): bool => $record->reversal !== null),
                    TextEntry::make('void_reason')->label('Alasan pembatalan')->visible(fn (Journal $record): bool => filled($record->void_reason))->columnSpan(2),
                ]),
            Section::make('Baris jurnal')
                ->columnSpanFull()
                ->schema([
                    RepeatableEntry::make('lines')
                        ->hiddenLabel()
                        ->table([
                            RepeatableEntry\TableColumn::make('Akun'),
                            RepeatableEntry\TableColumn::make('Pusat biaya'),
                            RepeatableEntry\TableColumn::make('Debit')->alignment('end'),
                            RepeatableEntry\TableColumn::make('Kredit')->alignment('end'),
                            RepeatableEntry\TableColumn::make('Memo'),
                        ])
                        ->schema([
                            TextEntry::make('account_id')->state(fn (JournalLine $record): string => $record->account->label()),
                            TextEntry::make('costCenter.name')->placeholder('-'),
                            TextEntry::make('debit')->formatStateUsing(fn (int $state): string => MoneyColumn::plain($state))->alignEnd(),
                            TextEntry::make('credit')->formatStateUsing(fn (int $state): string => MoneyColumn::plain($state))->alignEnd(),
                            TextEntry::make('memo')->placeholder(''),
                        ]),
                ]),
            Section::make('Pemohon')
                ->columns(2)
                ->columnSpanFull()
                ->visible(fn (Journal $record): bool => $record->source_type === Journal::SOURCE_MANUAL)
                ->schema([
                    TextEntry::make('submitter.name')->label('Dibuat oleh')->placeholder('-'),
                    TextEntry::make('attachment_path')->label('Bukti')
                        ->state(fn (Journal $record): string => filled($record->attachment_path) ? 'Ada lampiran' : '-'),
                ]),
            RequestInfolist::timeline()->visible(fn (Journal $record): bool => $record->source_type === Journal::SOURCE_MANUAL),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('lines'))
            ->columns([
                TextColumn::make('number')->label('Nomor')->searchable()->placeholder('Menunggu persetujuan')->fontFamily('mono'),
                TextColumn::make('date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('description')->label('Keterangan')->limit(60)->wrap(),
                TextColumn::make('source_type')->label('Sumber')->badge()->color('gray')
                    ->formatStateUsing(fn (Journal $record): string => $record->sourceLabel()),
                TextColumn::make('total')->label('Total')->alignEnd()
                    ->state(fn (Journal $record): string => Money::format($record->totalDebit())),
                TextColumn::make('state')->label('Status')->badge(),
            ])
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('date')->orderByDesc('id'))
            ->filters([
                SelectFilter::make('state')->label('Status')->options(JournalState::options()),
                SelectFilter::make('source_type')->label('Sumber')->options(Journal::sourceOptions()),
                Filter::make('date')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal')->native(false),
                        DatePicker::make('until')->label('Sampai tanggal')->native(false),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('date', '>=', substr($date, 0, 10)))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->whereDate('date', '<=', substr($date, 0, 10)))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJournals::route('/'),
            'create' => CreateJournal::route('/create'),
            'view' => ViewJournal::route('/{record}'),
        ];
    }
}
