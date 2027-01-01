<?php

namespace App\Enums;

use App\Domain\Approvals\ApprovalHandler;
use App\Domain\Assets\ApplyApprovedExpenditure;
use App\Domain\Leave\ApplyApprovedLeave;
use App\Domain\Ledger\ApplyApprovedJournal;
use App\Domain\Overtime\ApplyApprovedOvertime;
use App\Domain\Payroll\ApplyApprovedLoan;
use App\Domain\Payroll\ApplyApprovedPayrollRun;
use App\Domain\Reports\ApplyApprovedSupplyRequest;
use App\Domain\Requests\ApplyApprovedCorrection;
use App\Domain\Requests\ApplyApprovedResignation;
use App\Models\AttendanceCorrection;
use App\Models\Expenditure;
use App\Models\Journal;
use App\Models\LeaveRequest;
use App\Models\Loan;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\Resignation;
use App\Models\SupplyRequest;
use App\Models\User;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

enum RequestType: string implements HasLabel
{
    case Leave = 'leave';
    case Overtime = 'overtime';
    case Resignation = 'resignation';
    case AttendanceCorrection = 'attendance_correction';
    case Loan = 'loan';
    case PayrollRun = 'payroll_run';
    case Expenditure = 'expenditure';
    case Journal = 'journal';
    case SupplyRequest = 'supply_request';

    public function label(): string
    {
        return match ($this) {
            self::Leave => 'Izin / Cuti / Sakit',
            self::Overtime => 'Lembur',
            self::Resignation => 'Resign',
            self::AttendanceCorrection => 'Koreksi Absensi',
            self::Loan => 'Kasbon',
            self::PayrollRun => 'Penggajian',
            self::Expenditure => 'Pengeluaran',
            self::Journal => 'Jurnal Manual',
            self::SupplyRequest => 'Permintaan Barang',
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
            self::Loan => Loan::class,
            self::PayrollRun => PayrollRun::class,
            self::Expenditure => Expenditure::class,
            self::Journal => Journal::class,
            self::SupplyRequest => SupplyRequest::class,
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
            self::Loan => ApplyApprovedLoan::class,
            self::PayrollRun => ApplyApprovedPayrollRun::class,
            self::Expenditure => ApplyApprovedExpenditure::class,
            self::Journal => ApplyApprovedJournal::class,
            self::SupplyRequest => ApplyApprovedSupplyRequest::class,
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
            self::Loan => [...$relations, 'installments'],
            self::PayrollRun => ['employee', 'submitter', 'period', 'approvalSteps.actor'],
            self::Expenditure => [...$relations, 'category', 'costCenter', 'journal'],
            self::Journal => ['employee', 'submitter', 'lines.account', 'lines.costCenter', 'approvalSteps.actor'],
            self::SupplyRequest => [...$relations, 'area', 'shipper'],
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
            self::Loan => 'loans',
            self::PayrollRun => 'payroll-runs',
            self::Expenditure => 'expenditures',
            self::Journal => 'journals',
            self::SupplyRequest => 'supply-requests',
        };
    }

    /**
     * Halaman detail pengajuan di web admin, bila resource-nya terdaftar.
     */
    public function adminUrl(int $id): ?string
    {
        if ($this === self::PayrollRun) {
            $periodId = PayrollRun::query()->whereKey($id)->value('payroll_period_id');
            $route = 'filament.admin.resources.payroll-periods.view';

            return $periodId !== null && Route::has($route) ? route($route, ['record' => $periodId]) : null;
        }

        $route = "filament.admin.resources.{$this->slug()}.view";

        return Route::has($route) ? route($route, ['record' => $id]) : null;
    }

    /**
     * Pengajuan pegawai yang tampil di aplikasi. Persetujuan penggajian dan jurnal manual hanya diproses di web admin.
     */
    public function isEmployeeRequest(): bool
    {
        return ! in_array($this, [self::PayrollRun, self::Journal], true);
    }

    /**
     * Role yang mengonfirmasi bila tidak ada langkah approval yang punya approver.
     */
    public function fallbackRole(): string
    {
        return match ($this) {
            self::Expenditure, self::Journal => User::ROLE_FINANCE,
            default => User::ROLE_ADMIN_HR,
        };
    }

    /**
     * Modul opsional tempat jenis pengajuan ini berada (null = selalu aktif).
     */
    public function module(): ?Module
    {
        return match ($this) {
            self::Loan, self::PayrollRun => Module::Payroll,
            self::Journal => Module::Finance,
            self::Expenditure => Module::Assets,
            self::Resignation => Module::Resignation,
            default => null,
        };
    }

    public function isEnabled(): bool
    {
        return $this->module()?->enabled() ?? true;
    }

    /**
     * Jenis pengajuan yang modulnya aktif di perusahaan ini.
     *
     * @return list<string>
     */
    public static function enabledValues(): array
    {
        return array_values(array_map(
            fn (self $type): string => $type->value,
            array_filter(self::cases(), fn (self $type): bool => $type->isEnabled()),
        ));
    }

    /**
     * @return list<string>
     */
    public static function employeeRequestValues(): array
    {
        return array_values(array_map(
            fn (self $type): string => $type->value,
            array_filter(self::cases(), fn (self $type): bool => $type->isEmployeeRequest() && $type->isEnabled()),
        ));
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
        foreach (array_filter(self::cases(), fn (self $case): bool => $case->isEnabled()) as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
