<?php

namespace App\Filament\Resources\LeaveRequests\Schemas;

use App\Domain\Leave\LeaveBalanceService;
use App\Enums\RequestType;
use App\Filament\Support\RequestForm;
use App\Models\Employee;
use App\Models\LeaveType;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class LeaveRequestForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Pengajuan izin / cuti')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        RequestForm::employee(),
                        Select::make('leave_type_id')
                            ->label('Jenis')
                            ->relationship('leaveType', 'name', fn (Builder $query): Builder => $query->where('is_active', true))
                            ->preload()
                            ->required()
                            ->live(),
                        DatePicker::make('start_date')
                            ->label('Mulai')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->required()
                            ->live(),
                        DatePicker::make('end_date')
                            ->label('Sampai')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->required()
                            ->afterOrEqual('start_date'),
                        Text::make(fn (Get $get): string => self::balanceInfo($get('employee_id')))
                            ->visible(fn (Get $get): bool => filled($get('employee_id'))
                                && (bool) LeaveType::query()->find($get('leave_type_id'))?->uses_leave_balance)
                            ->columnSpanFull(),
                        RequestForm::reason(),
                        RequestForm::attachment(RequestType::Leave, 'Wajib untuk jenis tertentu, misalnya surat dokter untuk sakit. Foto atau PDF, maksimal 5 MB.')
                            ->required(fn (Get $get): bool => (bool) LeaveType::query()->find($get('leave_type_id'))?->requires_attachment),
                    ]),
            ]);
    }

    private static function balanceInfo(mixed $employeeId): string
    {
        $employee = Employee::query()->find($employeeId);
        if ($employee === null) {
            return '';
        }

        $summary = app(LeaveBalanceService::class)->summary($employee, now()->year);

        if ($summary['entitlement'] === 0 && $summary['adjustment'] === 0 && $summary['eligible_from'] !== null) {
            return 'Belum berhak cuti tahunan, berhak mulai '.now()->parse($summary['eligible_from'])->translatedFormat('d M Y').'.';
        }

        return sprintf(
            'Saldo cuti tahunan %d: sisa %d hari (hak %d, penyesuaian %+d, terpakai %d, menunggu %d).',
            $summary['year'],
            $summary['remaining'],
            $summary['entitlement'],
            $summary['adjustment'],
            $summary['used'],
            $summary['pending'],
        );
    }
}
