<?php

namespace App\Filament\Support;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\User;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Dasar resource pengajuan: grup menu "Pengajuan", badge jumlah yang menunggu, dan cakupan data supervisor.
 */
abstract class BaseRequestResource extends Resource
{
    protected static string|UnitEnum|null $navigationGroup = 'Pengajuan';

    abstract public static function requestType(): RequestType;

    /**
     * Supervisor melihat pengajuan timnya dan pengajuan yang ia proses sebagai approver.
     *
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with([...static::requestType()->detailRelations(), 'submitter']);

        /** @var User|null $user */
        $user = auth()->user();

        if ($user?->isScopedToTeam()) {
            $query->where(fn (Builder $query) => $query
                ->whereHas('employee', fn (Builder $employee) => $employee->where('supervisor_id', $user->employee_id ?? 0))
                ->orWhereHas('approvalSteps', fn (Builder $step) => $step
                    ->where('approver_user_id', $user->id)
                    ->orWhere('acted_by', $user->id)));
        }

        return $query;
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = static::getEloquentQuery()->where('status', RequestStatus::Pending->value)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Menunggu persetujuan';
    }

    public static function getRecordTitle(?Model $record): string
    {
        return $record ? $record->employee?->name.' - '.$record->summary() : static::getModelLabel();
    }
}
