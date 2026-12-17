<?php

namespace App\Filament\Resources\Expenditures\Schemas;

use App\Enums\RequestType;
use App\Filament\Support\RequestForm;
use App\Models\CostCenter;
use App\Models\Expenditure;
use App\Models\ExpenditureCategory;
use App\Support\Money;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ExpenditureForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pengajuan pengeluaran')
                ->description('OPEX ≤ Rp5 jt: atasan lalu Keuangan. OPEX > Rp5 jt dan CAPEX (aset): ditambah Direktur. Batas bisa diubah di Alur Approval.')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    RequestForm::employee(),
                    Select::make('expenditure_category_id')
                        ->label('Kategori')
                        ->options(fn (): array => ExpenditureCategory::query()->where('is_active', true)->orderBy('kind')->orderBy('name')->get()
                            ->mapWithKeys(fn (ExpenditureCategory $category): array => [$category->id => ($category->kind->value === 'capex' ? 'CAPEX · ' : 'OPEX · ').$category->name])
                            ->all())
                        ->searchable()
                        ->required()
                        ->disabledOn('edit'),
                    TextInput::make('vendor')->label('Vendor / toko')->maxLength(150),
                    Select::make('cost_center_id')
                        ->label('Pusat biaya')
                        ->options(fn (): array => CostCenter::options())
                        ->searchable()
                        ->helperText('Kosongkan untuk memakai klien/divisi pegawai.'),
                    Repeater::make('items')
                        ->label('Barang / jasa')
                        ->columnSpanFull()
                        ->minItems(1)
                        ->defaultItems(1)
                        ->live()
                        ->table([
                            Repeater\TableColumn::make('Nama barang/jasa')->width('50%'),
                            Repeater\TableColumn::make('Jumlah'),
                            Repeater\TableColumn::make('Harga satuan'),
                        ])
                        ->schema([
                            TextInput::make('name')->required()->maxLength(150),
                            TextInput::make('qty')->integer()->minValue(1)->default(1)->required()->live(onBlur: true),
                            TextInput::make('price')->integer()->minValue(1)->prefix('Rp')->required()->live(onBlur: true),
                        ]),
                    Text::make(fn (Get $get): string => 'Total: '.Money::format(Expenditure::totalOf($get('items') ?? [])))->columnSpanFull(),
                    RequestForm::reason('Keperluan'),
                    RequestForm::attachment(RequestType::Expenditure, 'Penawaran harga / foto barang (opsional). Foto atau PDF, maksimal 5 MB.'),
                ]),
        ]);
    }
}
