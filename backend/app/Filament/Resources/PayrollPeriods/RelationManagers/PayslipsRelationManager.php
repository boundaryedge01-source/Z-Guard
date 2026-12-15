<?php

namespace App\Filament\Resources\PayrollPeriods\RelationManagers;

use App\Filament\Resources\Payslips\PayslipResource;
use App\Models\Payslip;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Daftar slip satu periode. Nominal didekripsi per baris; approver penggajian ikut melihat daftar ini.
 */
class PayslipsRelationManager extends RelationManager
{
    protected static string $relationship = 'payslips';

    protected static ?string $title = 'Slip gaji';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('view', $ownerRecord) ?? false;
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee.position', 'employee.department']))
            ->columns([
                TextColumn::make('employee.nip')->label('NIP')->searchable()->sortable(),
                TextColumn::make('employee.name')->label('Nama')->searchable()
                    ->description(fn (Payslip $record): ?string => $record->snapshot['employee']['position'] ?? $record->employee?->position?->name),
                TextColumn::make('employee.department.name')->label('Divisi')->placeholder('-')->toggleable(),
                TextColumn::make('gross')->label('Pendapatan')->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('deductions')->label('Potongan')->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('net')->label('Dibayar')->weight('bold')->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->color(fn (int $state): ?string => $state < 0 ? 'danger' : null),
                IconColumn::make('warnings')
                    ->label('Catatan')
                    ->state(fn (Payslip $record): bool => $record->warnings() !== [])
                    ->icon(fn (bool $state): ?Heroicon => $state ? Heroicon::OutlinedExclamationTriangle : null)
                    ->color('warning')
                    ->tooltip(fn (Payslip $record): ?string => implode("\n", $record->warnings()) ?: null),
                TextColumn::make('viewed_at')->label('Dibuka pegawai')->since()->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('employee_active')
                    ->label('Pegawai aktif')
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('employee', fn (Builder $employee) => $employee->where('is_active', true)),
                        false: fn (Builder $query) => $query->whereHas('employee', fn (Builder $employee) => $employee->where('is_active', false)),
                    ),
            ])
            ->defaultSort('employee_id')
            ->recordUrl(fn (Payslip $record): ?string => auth()->user()->can('view', $record) ? PayslipResource::getUrl('view', ['record' => $record]) : null)
            ->paginated([25, 50, 100]);
    }
}
