<?php

namespace App\Filament\Resources\PostReports;

use App\Enums\PostReportAudience;
use App\Enums\PostReportKind;
use App\Enums\PostReportStatus;
use App\Filament\Resources\PostReports\Pages\ListPostReports;
use App\Filament\Resources\PostReports\Pages\ViewPostReport;
use App\Models\PostReport;
use App\Models\User;
use App\Support\Crypto\EncryptedFiles;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

class PostReportResource extends Resource
{
    protected static ?string $model = PostReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;

    protected static string|UnitEnum|null $navigationGroup = 'Laporan Pos';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'post-reports';

    protected static ?string $modelLabel = 'laporan pos';

    protected static ?string $pluralModelLabel = 'Laporan & Temuan';

    protected static ?string $recordTitleAttribute = 'title';

    /**
     * Supervisor hanya melihat laporan anak buahnya.
     *
     * @return Builder<PostReport>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['employee', 'user', 'area.client', 'closer'])->withCount('replies');

        /** @var User|null $user */
        $user = auth()->user();
        if ($user?->isScopedToTeam()) {
            $query->whereHas('employee', fn (Builder $employee) => $employee->where('supervisor_id', $user->employee_id ?? 0));
        }

        return $query;
    }

    public static function getNavigationBadge(): ?string
    {
        $open = static::getEloquentQuery()
            ->where('kind', PostReportKind::Finding->value)
            ->where('status', '!=', PostReportStatus::Closed->value)
            ->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Temuan yang belum selesai';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Laporan')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('kind')->label('Jenis')->badge(),
                        TextEntry::make('audience')->label('Tujuan')->badge()->color('gray'),
                        TextEntry::make('employee.name')
                            ->label('Pelapor')
                            ->helperText(fn (PostReport $record): ?string => $record->employee?->nip),
                        TextEntry::make('area.full_name')->label('Pos / area')->placeholder('-'),
                        TextEntry::make('created_at')->label('Dikirim')->dateTime('d M Y, H:i'),
                        TextEntry::make('patrolScan.checkpoint.name')
                            ->label('Dari patroli')
                            ->placeholder('Bukan dari patroli')
                            ->formatStateUsing(fn (PostReport $record): string => $record->patrolScan
                                ? $record->patrolScan->checkpoint?->name.', pukul '.$record->patrolScan->scanned_at->format('H:i')
                                : '-'),
                        TextEntry::make('body')->label('Isi laporan')->columnSpan(3)->prose(),
                        ImageEntry::make('photo')
                            ->label('Foto')
                            ->state(fn (PostReport $record): ?string => app(EncryptedFiles::class)->temporaryUrl($record->photo_path))
                            ->url(fn (PostReport $record): ?string => app(EncryptedFiles::class)->temporaryUrl($record->photo_path), shouldOpenInNewTab: true)
                            ->imageWidth(220)
                            ->imageHeight(165)
                            ->placeholder('Tanpa foto'),
                        TextEntry::make('closed_at')
                            ->label('Ditutup')
                            ->visible(fn (PostReport $record): bool => $record->closed_at !== null)
                            ->formatStateUsing(fn (PostReport $record): string => $record->closed_at->format('d M Y, H:i').' oleh '.($record->closer?->name ?? '-')),
                    ]),
                Section::make('Perintah dan tindak lanjut')
                    ->columnSpanFull()
                    ->schema([
                        ViewEntry::make('replies')
                            ->hiddenLabel()
                            ->view('filament.reports.thread'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M, H:i')
                    ->sortable(),
                TextColumn::make('kind')
                    ->label('Jenis')
                    ->badge(),
                TextColumn::make('title')
                    ->label('Judul')
                    ->weight('medium')
                    ->description(fn (PostReport $record): string => Str::limit($record->body, 70))
                    ->searchable(['title', 'body'])
                    ->wrap(),
                TextColumn::make('employee.name')
                    ->label('Pelapor')
                    ->description(fn (PostReport $record): ?string => $record->area?->name),
                TextColumn::make('audience')
                    ->label('Tujuan')
                    ->badge()
                    ->color('gray')
                    ->toggleable(),
                TextColumn::make('replies_count')
                    ->label('Balasan')
                    ->alignEnd()
                    ->toggleable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('kind')->label('Jenis')->options(PostReportKind::options()),
                SelectFilter::make('status')->label('Status')->options(PostReportStatus::options()),
                SelectFilter::make('audience')->label('Tujuan')->options(PostReportAudience::options()),
                SelectFilter::make('area_id')->label('Area')->relationship('area', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                ViewAction::make()->label('Buka'),
            ])
            ->emptyStateHeading('Belum ada laporan dari pos')
            ->emptyStateDescription('Laporan informasi dan temuan dikirim petugas dari aplikasi. Kejanggalan saat patroli otomatis masuk ke sini.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPostReports::route('/'),
            'view' => ViewPostReport::route('/{record}'),
        ];
    }
}
