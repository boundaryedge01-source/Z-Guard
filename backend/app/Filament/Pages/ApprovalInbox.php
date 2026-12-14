<?php

namespace App\Filament\Pages;

use App\Domain\Approvals\ApprovalService;
use App\Enums\RequestType;
use App\Filament\Support\RequestActions;
use App\Models\ApprovalStep;
use App\Models\AttendanceCorrection;
use App\Models\LeaveRequest;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use UnitEnum;

/**
 * Inbox approval: semua pengajuan yang sedang menunggu keputusan user yang login, lintas jenis.
 */
class ApprovalInbox extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static string|UnitEnum|null $navigationGroup = 'Pengajuan';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Approval';

    protected static ?string $title = 'Menunggu persetujuan Anda';

    protected static ?string $slug = 'approvals';

    public static function canAccess(): bool
    {
        $user = self::user();

        return $user !== null
            && $user->is_active
            && ($user->can('requests.view') || $user->can('requests.manage') || self::pendingQuery($user)->exists());
    }

    public static function getNavigationBadge(): ?string
    {
        $user = self::user();
        $count = $user ? self::pendingQuery($user)->count() : 0;

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Menunggu keputusan Anda';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => self::pendingQuery(self::user())->with([
                'employee.department',
                'approvable' => fn (MorphTo $morph) => $morph->morphWith([
                    LeaveRequest::class => ['leaveType'],
                    AttendanceCorrection::class => ['shift'],
                ]),
            ]))
            ->columns([
                TextColumn::make('approvable_type')
                    ->label('Jenis')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (string $state): string => RequestType::from($state)->label()),
                TextColumn::make('employee.name')
                    ->label('Pegawai')
                    ->description(fn (ApprovalStep $record): string => trim(($record->employee?->nip ?? '').' · '.($record->employee?->department?->name ?? '-'), ' ·'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'employee',
                        fn (Builder $employee): Builder => $employee->where('name', 'like', "%{$search}%")->orWhere('nip', 'like', "%{$search}%"),
                    )),
                TextColumn::make('summary')
                    ->label('Pengajuan')
                    ->state(fn (ApprovalStep $record): string => RequestActions::request($record)->summary())
                    ->wrap(),
                TextColumn::make('label')
                    ->label('Tahap Anda')
                    ->formatStateUsing(fn (string $state, ApprovalStep $record): string => "{$record->sequence}. {$state}"),
                TextColumn::make('created_at')
                    ->label('Diajukan')
                    ->dateTime('d M Y H:i')
                    ->description(fn (ApprovalStep $record): string => $record->created_at->diffForHumans())
                    ->sortable(),
            ])
            ->defaultSort('created_at')
            ->filters([
                SelectFilter::make('approvable_type')
                    ->label('Jenis')
                    ->options(RequestType::options()),
            ])
            ->recordUrl(fn (ApprovalStep $record): ?string => RequestType::from($record->approvable_type)->adminUrl($record->approvable_id))
            ->recordActions([
                Action::make('open')
                    ->label('Detail')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->url(fn (ApprovalStep $record): ?string => RequestType::from($record->approvable_type)->adminUrl($record->approvable_id)),
                RequestActions::approve(),
                RequestActions::reject(),
            ])
            ->toolbarActions([
                RequestActions::bulkApprove(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedCheckBadge)
            ->emptyStateHeading('Tidak ada pengajuan yang menunggu')
            ->emptyStateDescription('Pengajuan baru yang perlu keputusan Anda akan muncul di sini.')
            ->poll('30s');
    }

    /**
     * @return Builder<ApprovalStep>
     */
    private static function pendingQuery(User $user): Builder
    {
        return app(ApprovalService::class)->pendingFor($user);
    }

    private static function user(): ?User
    {
        /** @var User|null */
        return auth()->user();
    }
}
