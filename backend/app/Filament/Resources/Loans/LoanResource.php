<?php

namespace App\Filament\Resources\Loans;

use App\Enums\Module;
use App\Enums\RequestType;
use App\Filament\Resources\Loans\Pages\CreateLoan;
use App\Filament\Resources\Loans\Pages\EditLoan;
use App\Filament\Resources\Loans\Pages\ListLoans;
use App\Filament\Resources\Loans\Pages\ViewLoan;
use App\Filament\Resources\Loans\Schemas\LoanForm;
use App\Filament\Resources\Loans\Schemas\LoanInfolist;
use App\Filament\Resources\Loans\Tables\LoansTable;
use App\Filament\Support\BaseRequestResource;
use App\Models\Loan;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class LoanResource extends BaseRequestResource
{
    /**
     * Modul opsional yang dimatikan untuk perusahaan ini: menu dan halamannya hilang.
     */
    public static function canAccess(): bool
    {
        return Module::Payroll->enabled() && parent::canAccess();
    }

    protected static ?string $model = Loan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'loans';

    protected static ?string $modelLabel = 'kasbon';

    protected static ?string $pluralModelLabel = 'Kasbon';

    public static function requestType(): RequestType
    {
        return RequestType::Loan;
    }

    public static function form(Schema $schema): Schema
    {
        return LoanForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return LoanInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LoansTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLoans::route('/'),
            'create' => CreateLoan::route('/create'),
            'view' => ViewLoan::route('/{record}'),
            'edit' => EditLoan::route('/{record}/edit'),
        ];
    }
}
