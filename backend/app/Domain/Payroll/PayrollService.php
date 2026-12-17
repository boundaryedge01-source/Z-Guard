<?php

namespace App\Domain\Payroll;

use App\Domain\Approvals\ApprovalService;
use App\Domain\Audit\AuditLogger;
use App\Domain\Ledger\LedgerException;
use App\Domain\Ledger\Postings\PayrollPosting;
use App\Enums\PayrollPeriodStatus;
use App\Models\Employee;
use App\Models\LoanInstallment;
use App\Models\PayrollAdjustment;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\SalaryComponent;
use App\Models\User;
use App\Notifications\PayslipReleased;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * Siklus periode gaji: penyesuaian → ajukan persetujuan → rilis ke pegawai → kunci.
 */
class PayrollService
{
    public function __construct(
        private PayrollRunner $runner,
        private ApprovalService $approvals,
        private AuditLogger $audit,
    ) {}

    /**
     * Tambah koreksi manual lalu hitung ulang slip periode.
     *
     * @throws PayrollException
     */
    public function adjust(PayrollPeriod $period, Employee $employee, SalaryComponent $component, int $amount, string $reason, User $actor): PayrollAdjustment
    {
        $this->ensureEditable($period);
        if (in_array($component->code, [SalaryComponent::PPH21, SalaryComponent::KASBON], true)) {
            throw new PayrollException('PPh 21 dan kasbon dihitung otomatis, tidak bisa disesuaikan manual.');
        }

        $adjustment = $period->adjustments()->create([
            'employee_id' => $employee->id,
            'salary_component_id' => $component->id,
            'amount' => $amount,
            'reason' => $reason,
            'created_by' => $actor->id,
        ]);

        $this->audit->record('payslip.adjusted', $period, [
            'period' => $period->code(),
            'employee_id' => $employee->id,
            'component' => $component->code,
        ], $actor);
        $this->runner->run($period, $actor);

        return $adjustment;
    }

    /**
     * @throws PayrollException
     */
    public function removeAdjustment(PayrollAdjustment $adjustment, User $actor): void
    {
        $period = $adjustment->period;
        $this->ensureEditable($period);

        $this->audit->record('payslip.adjustment_removed', $period, [
            'period' => $period->code(),
            'employee_id' => $adjustment->employee_id,
            'component' => $adjustment->component?->code,
        ], $actor);
        $adjustment->delete();
        $this->runner->run($period, $actor);
    }

    /**
     * Ajukan hasil hitung ke alur approval "Penggajian".
     *
     * @throws PayrollException
     */
    public function submit(PayrollPeriod $period, User $actor, ?string $note = null): PayrollRun
    {
        if ($period->status !== PayrollPeriodStatus::Calculated) {
            throw new PayrollException('Hitung gaji periode ini terlebih dulu sebelum diajukan.');
        }

        $run = DB::transaction(function () use ($period, $actor, $note): PayrollRun {
            $run = $period->runs()->create([
                'employee_id' => $actor->employee_id,
                'reason' => filled($note) ? $note : null,
                'totals' => $this->runner->totals($period),
                'submitted_by' => $actor->id,
            ]);
            $period->update(['status' => PayrollPeriodStatus::Pending]);

            return $run;
        });

        $this->approvals->submit($run);

        return $run->refresh();
    }

    /**
     * Rilis slip ke aplikasi pegawai, tandai cicilan kasbon sebagai terpotong, lalu posting jurnal beban gaji.
     *
     * @return ?string peringatan bila jurnal gaji belum bisa diposting (rilis slip tetap berhasil)
     *
     * @throws PayrollException
     */
    public function release(PayrollPeriod $period, User $actor): ?string
    {
        if ($period->status !== PayrollPeriodStatus::Approved) {
            throw new PayrollException('Slip hanya bisa dirilis setelah periode disetujui.');
        }

        DB::transaction(function () use ($period): void {
            LoanInstallment::query()
                ->whereIn('payslip_id', $period->payslips()->select('id'))
                ->whereNull('paid_at')
                ->update(['paid_at' => now()]);

            $period->update(['status' => PayrollPeriodStatus::Released, 'released_at' => now()]);
        });

        $this->audit->record('payroll.released', $period, ['period' => $period->code(), 'employees' => $period->employee_count], $actor);

        $users = User::query()
            ->where('is_active', true)
            ->whereIn('employee_id', $period->payslips()->select('employee_id'))
            ->get();
        Notification::send($users, new PayslipReleased($period));

        try {
            app(PayrollPosting::class)->postPayroll($period->refresh(), $actor);
        } catch (LedgerException|RuntimeException $exception) {
            // Mis. periode buku sudah ditutup atau bagan akun belum lengkap: posting bisa diulang dari halaman periode.
            return 'Jurnal gaji belum diposting: '.$exception->getMessage();
        }

        return null;
    }

    /**
     * Kunci periode yang sudah dirilis (tutup buku penggajian).
     *
     * @throws PayrollException
     */
    public function lock(PayrollPeriod $period, User $actor): void
    {
        if ($period->status !== PayrollPeriodStatus::Released) {
            throw new PayrollException('Periode hanya bisa dikunci setelah slip dirilis.');
        }

        $period->update(['status' => PayrollPeriodStatus::Locked, 'locked_at' => now()]);
        $this->audit->record('payroll.locked', $period, ['period' => $period->code()], $actor);
    }

    /**
     * @throws PayrollException
     */
    private function ensureEditable(PayrollPeriod $period): void
    {
        if (! $period->status->isEditable()) {
            throw new PayrollException('Periode '.$period->label().' sudah '.mb_strtolower($period->status->label()).', penyesuaian tidak bisa diubah.');
        }
    }
}
