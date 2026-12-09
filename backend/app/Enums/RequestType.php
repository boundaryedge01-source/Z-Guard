<?php

namespace App\Enums;

use App\Domain\Approvals\ApprovalHandler;
use App\Domain\Leave\ApplyApprovedLeave;
use App\Domain\Overtime\ApplyApprovedOvertime;
use App\Domain\Requests\ApplyApprovedCorrection;
use App\Domain\Requests\ApplyApprovedResignation;
use App\Models\AttendanceCorrection;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\Resignation;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

enum RequestType: string implements HasLabel
{
    case Leave = 'leave';
    case Overtime = 'overtime';
    case Resignation = 'resignation';
    case AttendanceCorrection = 'attendance_correction';

    public function label(): string
    {
        return match ($this) {
            self::Leave => 'Izin / Cuti / Sakit',
            self::Overtime => 'Lembur',
            self::Resignation => 'Resign',
            self::AttendanceCorrection => 'Koreksi Absensi',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    /**
     * @return class-string<Model>
     */
    public function modelClass(): string
    {
        return match ($this) {
            self::Leave => LeaveRequest::class,
            self::Overtime => OvertimeRequest::class,
            self::Resignation => Resignation::class,
            self::AttendanceCorrection => AttendanceCorrection::class,
        };
    }

    /**
     * Kelas yang menerapkan efek pengajuan setelah disetujui penuh.
     *
     * @return class-string<ApprovalHandler>
     */
    public function handlerClass(): string
    {
        return match ($this) {
            self::Leave => ApplyApprovedLeave::class,
            self::Overtime => ApplyApprovedOvertime::class,
            self::Resignation => ApplyApprovedResignation::class,
            self::AttendanceCorrection => ApplyApprovedCorrection::class,
        };
    }

    /**
     * Relasi yang dimuat untuk menampilkan detail pengajuan.
     *
     * @return list<string>
     */
    public function detailRelations(): array
    {
        $relations = ['employee.position', 'employee.department', 'approvalSteps.actor'];

        return match ($this) {
            self::Leave => [...$relations, 'leaveType'],
            self::AttendanceCorrection => [...$relations, 'shift'],
            default => $relations,
        };
    }

    /**
     * Segmen URL untuk API aplikasi dan resource web admin.
     */
    public function slug(): string
    {
        return match ($this) {
            self::Leave => 'leave-requests',
            self::Overtime => 'overtime-requests',
            self::Resignation => 'resignations',
            self::AttendanceCorrection => 'attendance-corrections',
        };
    }

    /**
     * Halaman detail pengajuan di web admin, bila resource-nya terdaftar.
     */
    public function adminUrl(int $id): ?string
    {
        $route = "filament.admin.resources.{$this->slug()}.view";

        return Route::has($route) ? route($route, ['record' => $id]) : null;
    }

    /**
     * Peta morph untuk tabel approval_steps (approvable_type).
     *
     * @return array<string, class-string<Model>>
     */
    public static function morphMap(): array
    {
        $map = [];
        foreach (self::cases() as $case) {
            $map[$case->value] = $case->modelClass();
        }

        return $map;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
