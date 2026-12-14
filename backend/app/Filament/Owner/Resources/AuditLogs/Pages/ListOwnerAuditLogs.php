<?php

namespace App\Filament\Owner\Resources\AuditLogs\Pages;

use App\Filament\Owner\Resources\AuditLogs\OwnerAuditLogResource;
use App\Filament\Support\AuditLogTable;
use Filament\Resources\Pages\ListRecords;

class ListOwnerAuditLogs extends ListRecords
{
    protected static string $resource = OwnerAuditLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            AuditLogTable::verifyAction(),
        ];
    }
}
