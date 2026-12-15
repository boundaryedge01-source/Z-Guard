<?php

namespace App\Filament\Support;

use App\Domain\Payroll\SalaryStructure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

/**
 * Daftar nominal komponen gaji (dipakai di Gaji per Jabatan dan Gaji Pegawai).
 */
class SalaryItemsRepeater
{
    public static function make(string $label, ?string $helper = null): Repeater
    {
        return Repeater::make('items')
            ->label($label)
            ->helperText($helper)
            ->columns(2)
            ->defaultItems(0)
            ->addActionLabel('Tambah komponen')
            ->reorderable(false)
            ->schema([
                Select::make('salary_component_id')
                    ->label('Komponen')
                    ->options(fn (): array => SalaryStructure::componentOptions())
                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                    ->required(),
                TextInput::make('amount')
                    ->label('Nominal')
                    ->prefix('Rp')
                    ->integer()
                    ->minValue(0)
                    ->required()
                    ->helperText('Komponen harian: nominal per hari hadir.'),
            ]);
    }
}
