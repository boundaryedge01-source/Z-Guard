<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Support\Pages\ListRequests;

class ListLoans extends ListRequests
{
    protected static string $resource = LoanResource::class;
}
