<?php

namespace App\Domain\Payroll;

use App\Domain\Approvals\ApprovalException;
use App\Domain\Approvals\ApprovalService;
use App\Domain\Requests\RequestAttachmentService;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Setting;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan kasbon pegawai. Hanya boleh satu kasbon yang masih berjalan (menunggu atau belum lunas).
 */
class LoanService
{
    public function __construct(
        private ApprovalService $approvals,
        private RequestAttachmentService $attachments,
    ) {}

    /**
     * @param  array{amount: int|string, tenor_months: int|string, reason: string}  $data
     *
     * @throws ValidationException
     */
    public function create(Employee $employee, array $data, UploadedFile|string|null $attachment, User $submittedBy): Loan
    {
        $attributes = $this->validate($employee, $data);

        $loan = DB::transaction(fn (): Loan => Loan::query()->create([
            ...$attributes,
            'employee_id' => $employee->id,
            'reason' => $data['reason'],
            'attachment_path' => $this->attachments->persist($attachment, null, RequestType::Loan),
            'submitted_by' => $submittedBy->id,
        ]));

        $this->approvals->submit($loan);

        return $loan->refresh();
    }

    /**
     * @param  array{amount: int|string, tenor_months: int|string, reason: string}  $data
     *
     * @throws ValidationException|ApprovalException
     */
    public function update(Loan $loan, array $data, UploadedFile|string|null $attachment): Loan
    {
        if (! $loan->isEditable()) {
            throw new ApprovalException('not_editable', 'Pengajuan sudah diproses dan tidak bisa diubah.');
        }

        $loan->update([
            ...$this->validate($loan->employee, $data, $loan->id),
            'reason' => $data['reason'],
            'attachment_path' => $this->attachments->persist($attachment, $loan->attachment_path, RequestType::Loan),
        ]);

        return $loan->refresh();
    }

    /**
     * Ringkasan kasbon pegawai untuk aplikasi.
     *
     * @return array{outstanding: int, active_loans: int, next_installment: ?array{period: string, amount: int}}
     */
    public function summary(Employee $employee): array
    {
        $unpaid = LoanInstallment::query()
            ->whereHas('loan', fn (Builder $loan) => $loan->where('employee_id', $employee->id)->where('status', RequestStatus::Approved->value))
            ->whereNull('paid_at')
            ->orderBy('period')
            ->get();

        $next = $unpaid->first();

        return [
            'outstanding' => (int) $unpaid->sum('amount'),
            'active_loans' => $unpaid->pluck('loan_id')->unique()->count(),
            'next_installment' => $next ? ['period' => $next->period, 'amount' => (int) $next->amount] : null,
        ];
    }

    /**
     * @param  array{amount: int|string, tenor_months: int|string, reason: string}  $data
     * @return array{amount: int, tenor_months: int}
     *
     * @throws ValidationException
     */
    private function validate(Employee $employee, array $data, ?int $ignoreId = null): array
    {
        $amount = (int) $data['amount'];
        $tenor = (int) $data['tenor_months'];
        $maxTenor = max(1, (int) Setting::get('payroll.loan_max_tenor', 12));
        $maxAmount = (int) Setting::get('payroll.loan_max_amount', 0);

        if ($amount < 50000) {
            throw ValidationException::withMessages(['amount' => 'Nominal kasbon minimal Rp 50.000.']);
        }

        if ($maxAmount > 0 && $amount > $maxAmount) {
            throw ValidationException::withMessages(['amount' => 'Nominal kasbon maksimal '.Money::format($maxAmount).'.']);
        }

        if ($tenor < 1 || $tenor > $maxTenor) {
            throw ValidationException::withMessages(['tenor_months' => "Lama cicilan 1 sampai {$maxTenor} bulan."]);
        }

        $pending = Loan::query()
            ->where('employee_id', $employee->id)
            ->where('status', RequestStatus::Pending->value)
            ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->exists();
        $running = LoanInstallment::query()
            ->whereNull('paid_at')
            ->whereHas('loan', fn (Builder $loan) => $loan->where('employee_id', $employee->id)->where('status', RequestStatus::Approved->value))
            ->exists();
        if ($pending || $running) {
            throw ValidationException::withMessages(['amount' => 'Masih ada kasbon yang menunggu persetujuan atau belum lunas.']);
        }

        return ['amount' => $amount, 'tenor_months' => $tenor];
    }
}
