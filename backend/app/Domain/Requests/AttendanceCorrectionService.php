<?php

namespace App\Domain\Requests;

use App\Domain\Approvals\ApprovalException;
use App\Domain\Approvals\ApprovalService;
use App\Enums\AttendanceStatus;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan koreksi absensi oleh pegawai (lupa absen masuk/pulang, status salah).
 */
class AttendanceCorrectionService
{
    public function __construct(
        private ApprovalService $approvals,
        private RequestAttachmentService $attachments,
    ) {}

    /**
     * @param  array{work_date: string, requested_status: string, shift_id?: ?int, requested_check_in?: ?string, requested_check_out?: ?string, reason: string}  $data
     *
     * @throws ValidationException
     */
    public function create(Employee $employee, array $data, UploadedFile|string|null $attachment, User $submittedBy): AttendanceCorrection
    {
        $attributes = $this->validate($employee, $data);

        $request = DB::transaction(fn (): AttendanceCorrection => AttendanceCorrection::query()->create([
            ...$attributes,
            'employee_id' => $employee->id,
            'reason' => $data['reason'],
            'attachment_path' => $this->attachments->persist($attachment, null, RequestType::AttendanceCorrection),
            'submitted_by' => $submittedBy->id,
        ]));

        $this->approvals->submit($request);

        return $request->refresh();
    }

    /**
     * @param  array{work_date: string, requested_status: string, shift_id?: ?int, requested_check_in?: ?string, requested_check_out?: ?string, reason: string}  $data
     *
     * @throws ValidationException|ApprovalException
     */
    public function update(AttendanceCorrection $request, array $data, UploadedFile|string|null $attachment): AttendanceCorrection
    {
        if (! $request->isEditable()) {
            throw new ApprovalException('not_editable', 'Pengajuan sudah diproses dan tidak bisa diubah.');
        }

        $request->update([
            ...$this->validate($request->employee, $data, $request->id),
            'reason' => $data['reason'],
            'attachment_path' => $this->attachments->persist($attachment, $request->attachment_path, RequestType::AttendanceCorrection),
        ]);

        return $request->refresh();
    }

    /**
     * Terapkan koreksi yang disetujui ke data absensi (buat baru bila belum ada).
     */
    public function apply(AttendanceCorrection $correction, User $actor): Attendance
    {
        $workDate = CarbonImmutable::parse($correction->work_date->toDateString());
        $attendance = Attendance::query()
            ->where('employee_id', $correction->employee_id)
            ->whereDate('work_date', $workDate->toDateString())
            ->first() ?? new Attendance([
                'employee_id' => $correction->employee_id,
                'work_date' => $workDate->toDateString(),
                'area_id' => $correction->employee?->area_id,
            ]);

        $shift = $correction->shift ?? $attendance->shift;
        $status = $correction->requested_status;
        $values = ['status' => $status];

        if ($shift !== null) {
            [$start, $end] = $shift->scheduleFor($workDate);
            $values += ['shift_id' => $shift->id, 'scheduled_start' => $start, 'scheduled_end' => $end];
        }

        if ($status === AttendanceStatus::Hadir) {
            if ($correction->requested_check_in) {
                $checkIn = $this->timeOn($workDate, $correction->requested_check_in, $shift);
                $values['check_in_at'] = $checkIn;

                $scheduledStart = $values['scheduled_start'] ?? $attendance->scheduled_start;
                $lateMinutes = $scheduledStart && $checkIn->greaterThan($scheduledStart) ? (int) $scheduledStart->diffInMinutes($checkIn) : 0;
                $values['late_minutes'] = $lateMinutes;
                $values['status'] = $shift && $lateMinutes > $shift->late_tolerance_minutes ? AttendanceStatus::Terlambat : AttendanceStatus::Hadir;
            }

            if ($correction->requested_check_out) {
                $checkIn = $values['check_in_at'] ?? $attendance->check_in_at;
                $checkOut = $this->timeOn($workDate, $correction->requested_check_out, $shift);
                if ($checkIn !== null && $checkOut->lessThanOrEqualTo($checkIn)) {
                    $checkOut = $checkOut->addDay();
                }
                $values['check_out_at'] = $checkOut;
            }

            if (! $correction->requested_check_in && $attendance->exists && $attendance->status === AttendanceStatus::Terlambat) {
                unset($values['status']);
            }
        } else {
            $values['late_minutes'] = 0;
        }

        $values['note'] = trim(($attendance->note ? $attendance->note."\n" : '').sprintf('Koreksi #%d disetujui oleh %s.', $correction->id, $actor->name));

        $attendance->fill($values)->save();
        $correction->forceFill(['attendance_id' => $attendance->id])->save();

        return $attendance;
    }

    private function timeOn(CarbonImmutable $workDate, string $time, ?Shift $shift): CarbonImmutable
    {
        $moment = CarbonImmutable::parse($workDate->toDateString().' '.$time);

        // Shift malam: jam di bawah jam mulai shift berarti keesokan harinya.
        if ($shift?->crossesMidnight() && substr($time, 0, 5) < substr($shift->start_time, 0, 5)) {
            $moment = $moment->addDay();
        }

        return $moment;
    }

    /**
     * @param  array{work_date: string, requested_status: string, shift_id?: ?int, requested_check_in?: ?string, requested_check_out?: ?string, reason: string}  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validate(Employee $employee, array $data, ?int $ignoreId = null): array
    {
        $workDate = CarbonImmutable::parse($data['work_date'])->startOfDay();
        $maxDays = (int) Setting::get('attendance.correction_max_days', 30);
        PayrollPeriod::ensureOpen($workDate, 'work_date');

        if ($workDate->greaterThan(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['work_date' => 'Koreksi hanya untuk tanggal yang sudah lewat atau hari ini.']);
        }

        if ($workDate->lessThan(CarbonImmutable::today()->subDays($maxDays))) {
            throw ValidationException::withMessages(['work_date' => "Koreksi absensi maksimal {$maxDays} hari ke belakang."]);
        }

        $status = AttendanceStatus::tryFrom((string) $data['requested_status']);
        if (! in_array($status, AttendanceCorrection::ALLOWED_STATUSES, true)) {
            throw ValidationException::withMessages(['requested_status' => 'Status koreksi tidak valid. Untuk izin/sakit/cuti gunakan pengajuan izin.']);
        }

        $attendance = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $workDate->toDateString())
            ->first();

        $checkIn = $data['requested_check_in'] ?? null;
        $checkOut = $data['requested_check_out'] ?? null;
        if ($status === AttendanceStatus::Hadir && blank($checkIn) && blank($checkOut)) {
            throw ValidationException::withMessages(['requested_check_in' => 'Isi jam masuk dan/atau jam pulang yang benar.']);
        }

        if ($status === AttendanceStatus::Hadir && blank($checkIn) && $attendance?->check_in_at === null) {
            throw ValidationException::withMessages(['requested_check_in' => 'Belum ada absen masuk pada tanggal ini, isi jam masuk.']);
        }

        $shiftId = $data['shift_id'] ?? null;
        if ($status === AttendanceStatus::Hadir && blank($shiftId) && $attendance?->shift_id === null) {
            throw ValidationException::withMessages(['shift_id' => 'Pilih shift kerja pada tanggal tersebut.']);
        }

        $pending = AttendanceCorrection::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $workDate->toDateString())
            ->where('status', RequestStatus::Pending->value)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
        if ($pending) {
            throw ValidationException::withMessages(['work_date' => 'Masih ada koreksi yang menunggu persetujuan untuk tanggal ini.']);
        }

        return [
            'work_date' => $workDate->toDateString(),
            'attendance_id' => $attendance?->id,
            'shift_id' => filled($shiftId) ? (int) $shiftId : $attendance?->shift_id,
            'requested_status' => $status,
            'requested_check_in' => filled($checkIn) ? substr($checkIn, 0, 5) : null,
            'requested_check_out' => filled($checkOut) ? substr($checkOut, 0, 5) : null,
        ];
    }
}
