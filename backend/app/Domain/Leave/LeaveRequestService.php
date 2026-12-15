<?php

namespace App\Domain\Leave;

use App\Domain\Approvals\ApprovalException;
use App\Domain\Approvals\ApprovalService;
use App\Domain\Requests\RequestAttachmentService;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollPeriod;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan izin, sakit, dan cuti beserta aturan bisnisnya.
 */
class LeaveRequestService
{
    public function __construct(
        private ApprovalService $approvals,
        private LeaveBalanceService $balances,
        private RequestAttachmentService $attachments,
    ) {}

    /**
     * @param  array{leave_type_id: int|string, start_date: string, end_date: string, reason: string}  $data
     *
     * @throws ValidationException
     */
    public function create(Employee $employee, array $data, UploadedFile|string|null $attachment, User $submittedBy): LeaveRequest
    {
        [$leaveType, $start, $end, $days] = $this->validate($employee, $data, filled($attachment));

        $request = DB::transaction(fn (): LeaveRequest => LeaveRequest::query()->create([
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'days' => $days,
            'reason' => $data['reason'],
            'attachment_path' => $this->attachments->persist($attachment, null, RequestType::Leave),
            'submitted_by' => $submittedBy->id,
        ]));

        $this->approvals->submit($request);

        return $request->refresh();
    }

    /**
     * Ubah pengajuan yang belum diproses approver mana pun.
     *
     * @param  array{leave_type_id: int|string, start_date: string, end_date: string, reason: string}  $data
     *
     * @throws ValidationException|ApprovalException
     */
    public function update(LeaveRequest $request, array $data, UploadedFile|string|null $attachment): LeaveRequest
    {
        if (! $request->isEditable()) {
            throw new ApprovalException('not_editable', 'Pengajuan sudah diproses dan tidak bisa diubah.');
        }

        [$leaveType, $start, $end, $days] = $this->validate(
            $request->employee,
            $data,
            filled($attachment) || filled($request->attachment_path),
            $request->id,
        );

        $request->update([
            'leave_type_id' => $leaveType->id,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'days' => $days,
            'reason' => $data['reason'],
            'attachment_path' => $this->attachments->persist($attachment, $request->attachment_path, RequestType::Leave),
        ]);

        return $request->refresh();
    }

    /**
     * Tanggal yang dihitung sebagai hari izin: tanpa libur nasional, dan tanpa Sabtu/Minggu bila diatur.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function countedDates(CarbonInterface $start, CarbonInterface $end): Collection
    {
        $holidays = Holiday::query()
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->pluck('date')
            ->map(fn (mixed $date): string => CarbonImmutable::parse($date)->toDateString())
            ->all();
        $excludeWeekends = (bool) Setting::get('leave.exclude_weekends', false);

        return collect(CarbonPeriod::create($start->toDateString(), $end->toDateString()))
            ->map(fn (CarbonInterface $date): CarbonImmutable => CarbonImmutable::parse($date->toDateString()))
            ->reject(fn (CarbonImmutable $date): bool => in_array($date->toDateString(), $holidays, true)
                || ($excludeWeekends && $date->isWeekend()))
            ->values();
    }

    /**
     * @param  array{leave_type_id: int|string, start_date: string, end_date: string, reason: string}  $data
     * @return array{0: LeaveType, 1: CarbonImmutable, 2: CarbonImmutable, 3: int}
     *
     * @throws ValidationException
     */
    private function validate(Employee $employee, array $data, bool $hasAttachment, ?int $ignoreId = null): array
    {
        $leaveType = LeaveType::query()->where('is_active', true)->find($data['leave_type_id']);
        if ($leaveType === null) {
            throw ValidationException::withMessages(['leave_type_id' => 'Jenis izin tidak tersedia.']);
        }

        $start = CarbonImmutable::parse($data['start_date'])->startOfDay();
        $end = CarbonImmutable::parse($data['end_date'])->startOfDay();
        if ($end->lessThan($start)) {
            throw ValidationException::withMessages(['end_date' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.']);
        }

        if ($start->diffInDays($end) > 90) {
            throw ValidationException::withMessages(['end_date' => 'Rentang izin maksimal 90 hari.']);
        }

        PayrollPeriod::ensureOpen($start, 'start_date');
        PayrollPeriod::ensureOpen($end, 'end_date');

        $maxBackdate = (int) Setting::get('leave.max_backdate_days', 7);
        if ($start->lessThan(CarbonImmutable::today()->subDays($maxBackdate))) {
            throw ValidationException::withMessages(['start_date' => "Pengajuan mundur maksimal {$maxBackdate} hari."]);
        }

        $days = $this->countedDates($start, $end)->count();
        if ($days === 0) {
            throw ValidationException::withMessages(['start_date' => 'Rentang tanggal hanya berisi hari libur.']);
        }

        $overlap = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', RequestStatus::activeValues())
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['start_date' => 'Sudah ada pengajuan izin/cuti pada tanggal tersebut.']);
        }

        if ($leaveType->requires_attachment && ! $hasAttachment) {
            throw ValidationException::withMessages(['attachment' => "Lampiran wajib untuk {$leaveType->name}."]);
        }

        if ($leaveType->quota_days !== null) {
            $usedOfType = (int) LeaveRequest::query()
                ->where('employee_id', $employee->id)
                ->where('leave_type_id', $leaveType->id)
                ->whereIn('status', RequestStatus::activeValues())
                ->whereYear('start_date', $start->year)
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->sum('days');

            if ($usedOfType + $days > $leaveType->quota_days) {
                $left = max(0, $leaveType->quota_days - $usedOfType);
                throw ValidationException::withMessages(['end_date' => "Kuota {$leaveType->name} tahun {$start->year} tersisa {$left} hari."]);
            }
        }

        if ($leaveType->uses_leave_balance) {
            $eligibleFrom = $employee->annualLeaveEligibleFrom();
            if ($eligibleFrom === null || $start->lessThan($eligibleFrom->copy()->startOfDay())) {
                throw ValidationException::withMessages(['start_date' => $eligibleFrom
                    ? 'Cuti tahunan baru bisa diambil mulai '.$eligibleFrom->locale('id')->translatedFormat('j F Y').' (setelah 12 bulan kerja).'
                    : 'Tanggal masuk kerja belum diisi. Hubungi HRD.']);
            }

            $remaining = $this->balances->remaining($employee, $start->year, $ignoreId);
            if ($days > $remaining) {
                throw ValidationException::withMessages(['end_date' => "Saldo cuti tahun {$start->year} tersisa {$remaining} hari, diajukan {$days} hari."]);
            }
        }

        return [$leaveType, $start, $end, $days];
    }
}
