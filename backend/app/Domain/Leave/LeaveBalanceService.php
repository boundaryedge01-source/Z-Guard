<?php

namespace App\Domain\Leave;

use App\Enums\RequestStatus;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\Setting;
use Carbon\CarbonInterface;

/**
 * Saldo cuti tahunan: hak 12 hari (pengaturan leave.annual_days) per tahun kalender setelah 12 bulan kerja,
 * reset setiap 1 Januari tanpa sisa yang dibawa, ditambah penyesuaian manual HR.
 */
class LeaveBalanceService
{
    public function annualDays(): int
    {
        return (int) Setting::get('leave.annual_days', 12);
    }

    /**
     * Hak cuti pada tahun tertentu: penuh bila masa kerja 12 bulan tercapai paling lambat akhir tahun itu.
     */
    public function entitlement(Employee $employee, int $year): int
    {
        $eligibleFrom = $employee->annualLeaveEligibleFrom();

        if ($eligibleFrom === null || $eligibleFrom->year > $year) {
            return 0;
        }

        return $this->annualDays();
    }

    public function adjustment(Employee $employee, int $year): int
    {
        return (int) LeaveBalance::query()
            ->where('employee_id', $employee->id)
            ->where('year', $year)
            ->value('adjustment_days');
    }

    /**
     * Hari cuti yang sudah dipakai (disetujui) dan yang masih menunggu, untuk jenis yang memotong saldo.
     *
     * @return array{approved: int, pending: int}
     */
    public function used(Employee $employee, int $year, ?int $ignoreRequestId = null): array
    {
        $rows = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', RequestStatus::activeValues())
            ->whereYear('start_date', $year)
            ->whereHas('leaveType', fn ($query) => $query->where('uses_leave_balance', true))
            ->when($ignoreRequestId, fn ($query) => $query->whereKeyNot($ignoreRequestId))
            ->selectRaw('status, sum(days) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'approved' => (int) ($rows[RequestStatus::Approved->value] ?? 0),
            'pending' => (int) ($rows[RequestStatus::Pending->value] ?? 0),
        ];
    }

    /**
     * Sisa saldo yang masih bisa diajukan (hak + penyesuaian - disetujui - menunggu).
     */
    public function remaining(Employee $employee, int $year, ?int $ignoreRequestId = null): int
    {
        $used = $this->used($employee, $year, $ignoreRequestId);

        return $this->entitlement($employee, $year) + $this->adjustment($employee, $year) - $used['approved'] - $used['pending'];
    }

    /**
     * @return array{year: int, entitlement: int, adjustment: int, used: int, pending: int, remaining: int, eligible_from: ?string}
     */
    public function summary(Employee $employee, int $year): array
    {
        $used = $this->used($employee, $year);
        $entitlement = $this->entitlement($employee, $year);
        $adjustment = $this->adjustment($employee, $year);

        /** @var ?CarbonInterface $eligibleFrom */
        $eligibleFrom = $employee->annualLeaveEligibleFrom();

        return [
            'year' => $year,
            'entitlement' => $entitlement,
            'adjustment' => $adjustment,
            'used' => $used['approved'],
            'pending' => $used['pending'],
            'remaining' => $entitlement + $adjustment - $used['approved'] - $used['pending'],
            'eligible_from' => $eligibleFrom?->toDateString(),
        ];
    }
}
