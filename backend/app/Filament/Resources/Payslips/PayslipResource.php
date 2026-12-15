<?php

namespace App\Filament\Resources\Payslips;

use App\Filament\Resources\Payslips\Pages\ViewPayslip;
use App\Models\Payslip;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;

/**
 * Detail slip gaji (dibuka dari halaman periode gaji, tidak tampil di menu).
 */
class PayslipResource extends Resource
{
    protected static ?string $model = Payslip::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'payslips';

    protected static ?string $modelLabel = 'slip gaji';

    protected static ?string $pluralModelLabel = 'Slip Gaji';

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof Payslip ? 'Slip '.$record->employee?->name.' – '.$record->period->label() : static::getModelLabel();
    }

    public static function getPages(): array
    {
        return [
            'view' => ViewPayslip::route('/{record}'),
        ];
    }
}
