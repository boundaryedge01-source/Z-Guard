<?php

namespace App\Filament\Resources\PayrollPeriods;

use App\Domain\Approvals\ApprovalService;
use App\Enums\Module;
use App\Enums\PayrollPeriodStatus;
use App\Filament\Resources\PayrollPeriods\Pages\ListPayrollPeriods;
use App\Filament\Resources\PayrollPeriods\Pages\ViewPayrollPeriod;
use App\Filament\Resources\PayrollPeriods\RelationManagers\PayslipsRelationManager;
use App\Models\ApprovalStep;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class PayrollPeriodResource extends Resource
{
    protected static ?string $model = PayrollPeriod::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Penggajian';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'payroll-periods';

    protected static ?string $modelLabel = 'periode gaji';

    protected static ?string $pluralModelLabel = 'Periode Gaji';

    /**
     * Approver penggajian (Admin HR, Direktur) boleh membuka halaman periode yang mereka proses,
     * tanpa melihat menu atau daftar periode. Izin per periode tetap diperiksa PayrollPeriodPolicy.
     */
    public static function canAccess(): bool
    {
        // Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
        if (! Module::Payroll->enabled()) {
            return false;
        }

        if (static::canViewAny()) {
            return true;
        }

        $user = auth()->user();

        return $user instanceof User && $user->is_active && static::isPayrollApprover($user);
    }

    public static function shouldRegisterNavigation(): bool
    {
        // Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
        if (! Module::Payroll->enabled()) {
            return false;
        }

        return static::canViewAny();
    }

    public static function isPayrollApprover(User $user): bool
    {
        return ApprovalStep::query()
            ->where('approvable_type', (new PayrollRun)->getMorphClass())
            ->where(fn ($query) => $query
                ->where('acted_by', $user->id)
                ->orWhereIn('id', app(ApprovalService::class)->pendingFor($user)->select('approval_steps.id')))
            ->exists();
    }

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof PayrollPeriod ? 'Gaji '.$record->label() : static::getModelLabel();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->orderByDesc('year')->orderByDesc('month'))
            ->columns([
                TextColumn::make('label')
                    ->label('Periode')
                    ->state(fn (PayrollPeriod $record): string => $record->label())
                    ->weight('bold'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('employee_count')->label('Pegawai'),
                TextColumn::make('calculated_at')->label('Dihitung')->dateTime('d M Y H:i')->placeholder('-'),
                TextColumn::make('released_at')->label('Dirilis')->dateTime('d M Y H:i')->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(PayrollPeriodStatus::options()),
                SelectFilter::make('year')->label('Tahun')->options(fn (): array => PayrollPeriod::query()->distinct()->orderByDesc('year')->pluck('year', 'year')->all()),
            ])
            ->recordUrl(fn (PayrollPeriod $record): string => static::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Belum ada periode gaji')
            ->emptyStateDescription('Buat periode untuk bulan yang akan digaji, atur komponen gaji, lalu tekan Hitung.');
    }

    public static function getRelations(): array
    {
        return [
            PayslipsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayrollPeriods::route('/'),
            'view' => ViewPayrollPeriod::route('/{record}'),
        ];
    }
}
