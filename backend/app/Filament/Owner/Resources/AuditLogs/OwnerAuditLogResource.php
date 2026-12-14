<?php

namespace App\Filament\Owner\Resources\AuditLogs;

use App\Filament\Owner\Resources\AuditLogs\Pages\ListOwnerAuditLogs;
use App\Filament\Support\AuditLogTable;
use App\Models\OwnerAuditLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Log audit panel pemilik: hanya baca.
 */
class OwnerAuditLogResource extends Resource
{
    protected static ?string $model = OwnerAuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 90;

    protected static ?string $modelLabel = 'log audit';

    protected static ?string $pluralModelLabel = 'Log Audit';

    protected static ?string $slug = 'audit-logs';

    public static function canViewAny(): bool
    {
        return auth('owner')->check();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return AuditLogTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOwnerAuditLogs::route('/'),
        ];
    }
}
