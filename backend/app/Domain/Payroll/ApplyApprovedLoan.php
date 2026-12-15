<?php

namespace App\Domain\Payroll;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalHandler;
use App\Models\Loan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Kasbon disetujui: buat jadwal cicilan rata mulai periode gaji bulan berikutnya (sisa pembagian di cicilan terakhir).
 */
class ApplyApprovedLoan implements ApprovalHandler
{
    public function handle(Model&Approvable $request, User $actor): void
    {
        /** @var Loan $request */
        if ($request->installments()->exists()) {
            return;
        }

        $amount = (int) $request->amount;
        $tenor = max(1, $request->tenor_months);
        $base = intdiv($amount, $tenor);
        $start = CarbonImmutable::today()->startOfMonth()->addMonth();

        for ($i = 1; $i <= $tenor; $i++) {
            $request->installments()->create([
                'sequence' => $i,
                'period' => $start->addMonths($i - 1)->format('Y-m'),
                'amount' => $i === $tenor ? $amount - $base * ($tenor - 1) : $base,
            ]);
        }
    }
}
