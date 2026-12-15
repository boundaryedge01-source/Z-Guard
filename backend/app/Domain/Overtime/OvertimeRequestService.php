<?php

namespace App\Domain\Overtime;

use App\Domain\Approvals\ApprovalException;
use App\Domain\Approvals\ApprovalService;
use App\Domain\Requests\RequestAttachmentService;
use App\Enums\OvertimeDayType;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\OvertimeRequest;
use App\Models\PayrollPeriod;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan lembur dengan batas PP 35/2021: maksimal 4 jam/hari dan 18 jam/minggu untuk lembur di hari kerja.
 */
class OvertimeRequestService
{
    public const MAX_WORKDAY_MINUTES = 240;

    public const MAX_WEEKLY_MINUTES = 1080;

    public function __construct(
        private ApprovalService $approvals,
        private RequestAttachmentService $attachments,
    ) {}

    /**
     * @param  array{work_date: string, start_time: string, end_time: string, reason: string, day_type?: OvertimeDayType|string|null}  $data
     *
     * @throws ValidationException
     */
    public function create(Employee $employee, array $data, UploadedFile|string|null $attachment, User $submittedBy): OvertimeRequest
    {
        $attributes = $this->validate($employee, $data);

        $request = DB::transaction(fn (): OvertimeRequest => OvertimeRequest::query()->create([
            ...$attributes,
            'employee_id' => $employee->id,
            'reason' => $data['reason'],
            'attachment_path' => $this->attachments->persist($attachment, null, RequestType::Overtime),
            'submitted_by' => $submittedBy->id,
        ]));

        $this->approvals->submit($request);

        return $request->refresh();
    }

    /**
     * @param  array{work_date: string, start_time: string, end_time: string, reason: string, day_type?: OvertimeDayType|string|null}  $data
     *
     * @throws ValidationException|ApprovalException
     */
    public function update(OvertimeRequest $request, array $data, UploadedFile|string|null $attachment): OvertimeRequest
    {
        if (! $request->isEditable()) {
            throw new ApprovalException('not_editable', 'Pengajuan sudah diproses dan tidak bisa diubah.');
        }

        $request->update([
            ...$this->validate($request->employee, $data, $request->id),
            'reason' => $data['reason'],
            'attachment_path' => $this->attachments->persist($attachment, $request->attachment_path, RequestType::Overtime),
        ]);

        return $request->refresh();
    }

    /**
     * Jenis hari otomatis: libur resmi bila tanggal ada di daftar hari libur, Minggu = istirahat mingguan.
     */
    public function detectDayType(CarbonImmutable $date): OvertimeDayType
    {
        if (Holiday::query()->whereDate('date', $date->toDateString())->exists()) {
            return OvertimeDayType::Holiday;
        }

        return $date->isSunday() ? OvertimeDayType::RestDay : OvertimeDayType::Workday;
    }

    /**
     * @param  array{work_date: string, start_time: string, end_time: string, reason: string, day_type?: OvertimeDayType|string|null}  $data
     * @return array{work_date: string, start_at: CarbonImmutable, end_at: CarbonImmutable, minutes: int, day_type: OvertimeDayType}
     *
     * @throws ValidationException
     */
    private function validate(Employee $employee, array $data, ?int $ignoreId = null): array
    {
        $workDate = CarbonImmutable::parse($data['work_date'])->startOfDay();
        $maxBackdate = (int) Setting::get('overtime.max_backdate_days', 7);
        if ($workDate->lessThan(CarbonImmutable::today()->subDays($maxBackdate))) {
            throw ValidationException::withMessages(['work_date' => "Pengajuan lembur mundur maksimal {$maxBackdate} hari."]);
        }

        PayrollPeriod::ensureOpen($workDate, 'work_date');

        if ($workDate->greaterThan(CarbonImmutable::today()->addDays(30))) {
            throw ValidationException::withMessages(['work_date' => 'Lembur hanya bisa diajukan paling jauh 30 hari ke depan.']);
        }

        $startAt = CarbonImmutable::parse($workDate->toDateString().' '.$data['start_time']);
        $endAt = CarbonImmutable::parse($workDate->toDateString().' '.$data['end_time']);
        if ($endAt->lessThanOrEqualTo($startAt)) {
            $endAt = $endAt->addDay();
        }

        $minutes = (int) $startAt->diffInMinutes($endAt);
        if ($minutes < 30) {
            throw ValidationException::withMessages(['end_time' => 'Durasi lembur minimal 30 menit.']);
        }

        $dayType = match (true) {
            ($data['day_type'] ?? null) instanceof OvertimeDayType => $data['day_type'],
            filled($data['day_type'] ?? null) => OvertimeDayType::from($data['day_type']),
            default => $this->detectDayType($workDate),
        };

        $overlap = OvertimeRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', RequestStatus::activeValues())
            ->where('start_at', '<', $endAt)
            ->where('end_at', '>', $startAt)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['start_time' => 'Jam lembur bertabrakan dengan pengajuan lembur lain.']);
        }

        if ($dayType === OvertimeDayType::Workday) {
            $this->ensureWithinLimits($employee, $workDate, $minutes, $ignoreId);
        }

        return [
            'work_date' => $workDate->toDateString(),
            'start_at' => $startAt,
            'end_at' => $endAt,
            'minutes' => $minutes,
            'day_type' => $dayType,
        ];
    }

    /**
     * @throws ValidationException
     */
    private function ensureWithinLimits(Employee $employee, CarbonImmutable $workDate, int $minutes, ?int $ignoreId): void
    {
        $workdayOvertime = fn () => OvertimeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('day_type', OvertimeDayType::Workday->value)
            ->whereIn('status', RequestStatus::activeValues())
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId));

        $sameDay = (int) $workdayOvertime()->whereDate('work_date', $workDate->toDateString())->sum('minutes');
        if ($sameDay + $minutes > self::MAX_WORKDAY_MINUTES) {
            throw ValidationException::withMessages(['end_time' => sprintf(
                'Lembur hari kerja maksimal 4 jam per hari (sudah diajukan %s jam pada tanggal ini).',
                rtrim(rtrim(number_format($sameDay / 60, 2, ',', ''), '0'), ','),
            )]);
        }

        $week = (int) $workdayOvertime()
            ->whereDate('work_date', '>=', $workDate->startOfWeek()->toDateString())
            ->whereDate('work_date', '<=', $workDate->endOfWeek()->toDateString())
            ->sum('minutes');
        if ($week + $minutes > self::MAX_WEEKLY_MINUTES) {
            throw ValidationException::withMessages(['end_time' => sprintf(
                'Lembur hari kerja maksimal 18 jam per minggu (minggu ini sudah %s jam).',
                rtrim(rtrim(number_format($week / 60, 2, ',', ''), '0'), ','),
            )]);
        }
    }
}
