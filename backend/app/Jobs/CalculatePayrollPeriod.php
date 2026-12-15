<?php

namespace App\Jobs;

use App\Domain\Payroll\PayrollException;
use App\Domain\Payroll\PayrollRunner;
use App\Models\PayrollPeriod;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Hitung gaji satu periode di antrean (konteks tenant ikut terbawa), lalu beri tahu admin yang memulai.
 */
class CalculatePayrollPeriod implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public function __construct(public int $periodId, public ?int $userId = null) {}

    public function handle(PayrollRunner $runner): void
    {
        $period = PayrollPeriod::query()->findOrFail($this->periodId);
        $user = $this->userId ? User::query()->find($this->userId) : null;

        try {
            $count = $runner->run($period, $user);
            $notification = Notification::make()
                ->success()
                ->title('Gaji '.$period->label().' selesai dihitung')
                ->body($count.' slip gaji dibuat. Periksa hasilnya sebelum diajukan.');
        } catch (PayrollException $exception) {
            $notification = Notification::make()->danger()->title('Gaji gagal dihitung')->body($exception->getMessage());
        }

        if ($user !== null) {
            $notification->sendToDatabase($user);
        }
    }
}
