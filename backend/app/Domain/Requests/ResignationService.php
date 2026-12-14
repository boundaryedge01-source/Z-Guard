<?php

namespace App\Domain\Requests;

use App\Domain\Approvals\ApprovalException;
use App\Domain\Approvals\ApprovalService;
use App\Domain\Employees\EmployeeAccountService;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\Employee;
use App\Models\Resignation;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan resign dan penonaktifan pegawai setelah hari kerja terakhir.
 */
class ResignationService
{
    public function __construct(
        private ApprovalService $approvals,
        private RequestAttachmentService $attachments,
        private EmployeeAccountService $accounts,
    ) {}

    /**
     * @param  array{last_working_date: string, reason: string}  $data
     * @param  bool  $allowPastDate  HR boleh mencatat resign yang tanggalnya sudah lewat
     *
     * @throws ValidationException
     */
    public function create(Employee $employee, array $data, UploadedFile|string|null $attachment, User $submittedBy, bool $allowPastDate = false): Resignation
    {
        $lastDay = $this->validate($employee, $data, $allowPastDate);

        $request = DB::transaction(fn (): Resignation => Resignation::query()->create([
            'employee_id' => $employee->id,
            'last_working_date' => $lastDay->toDateString(),
            'reason' => $data['reason'],
            'attachment_path' => $this->attachments->persist($attachment, null, RequestType::Resignation),
            'submitted_by' => $submittedBy->id,
        ]));

        $this->approvals->submit($request);

        return $request->refresh();
    }

    /**
     * @param  array{last_working_date: string, reason: string}  $data
     * @param  bool  $allowPastDate  HR boleh mencatat resign yang tanggalnya sudah lewat
     *
     * @throws ValidationException|ApprovalException
     */
    public function update(Resignation $request, array $data, UploadedFile|string|null $attachment, bool $allowPastDate = false): Resignation
    {
        if (! $request->isEditable()) {
            throw new ApprovalException('not_editable', 'Pengajuan sudah diproses dan tidak bisa diubah.');
        }

        $lastDay = $this->validate($request->employee, $data, $allowPastDate, $request->id);

        $request->update([
            'last_working_date' => $lastDay->toDateString(),
            'reason' => $data['reason'],
            'attachment_path' => $this->attachments->persist($attachment, $request->attachment_path, RequestType::Resignation),
        ]);

        return $request->refresh();
    }

    /**
     * Peringatan (bukan penolakan) bila pemberitahuan kurang dari masa yang diatur, default 30 hari.
     */
    public function noticeWarning(Resignation $request): ?string
    {
        $noticeDays = (int) Setting::get('resignation.notice_days', 30);
        $given = (int) CarbonImmutable::today()->diffInDays($request->last_working_date, false);

        if ($given >= $noticeDays) {
            return null;
        }

        return "Pengajuan resign sebaiknya paling lambat {$noticeDays} hari sebelum hari kerja terakhir (one month notice). Pengajuan tetap diteruskan ke atasan.";
    }

    /**
     * Nonaktifkan pegawai yang resign-nya sudah disetujui dan hari kerja terakhirnya sudah lewat.
     */
    public function applyDue(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::today();

        $due = Resignation::query()
            ->with('employee')
            ->where('status', RequestStatus::Approved->value)
            ->whereNull('applied_at')
            ->whereDate('last_working_date', '<', $today->toDateString())
            ->get();

        foreach ($due as $resignation) {
            $this->apply($resignation);
        }

        return $due->count();
    }

    public function apply(Resignation $resignation): void
    {
        DB::transaction(function () use ($resignation): void {
            $employee = $resignation->employee;
            if ($employee !== null) {
                $employee->update(['is_active' => false]);
                $this->accounts->sync($employee);
            }

            $resignation->forceFill(['applied_at' => now()])->save();
        });
    }

    /**
     * @param  array{last_working_date: string, reason: string}  $data
     *
     * @throws ValidationException
     */
    private function validate(Employee $employee, array $data, bool $allowPastDate, ?int $ignoreId = null): CarbonImmutable
    {
        $lastDay = CarbonImmutable::parse($data['last_working_date'])->startOfDay();
        if (! $allowPastDate && $lastDay->lessThan(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['last_working_date' => 'Hari kerja terakhir tidak boleh sebelum hari ini.']);
        }

        $exists = Resignation::query()
            ->where('employee_id', $employee->id)
            ->where(fn ($query) => $query
                ->where('status', RequestStatus::Pending->value)
                ->orWhere(fn ($query) => $query->where('status', RequestStatus::Approved->value)->whereNull('applied_at')))
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages(['last_working_date' => 'Masih ada pengajuan resign yang berjalan.']);
        }

        return $lastDay;
    }
}
