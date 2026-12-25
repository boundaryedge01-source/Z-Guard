<?php

use App\Domain\Ledger\ReportBuilder;
use App\Enums\PayrollPeriodStatus;
use App\Enums\RequestStatus;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Budget;
use App\Models\Expenditure;
use App\Models\Holiday;
use App\Models\Journal;
use App\Models\Loan;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\Resignation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoBusinessSeeder;
use Database\Seeders\DemoExtrasSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\TenantDatabaseSeeder;

it('fills a fresh company with complete, balanced demo data', function () {
    $this->travelTo('2026-12-17 10:00:00');
    (new TenantDatabaseSeeder)->run();
    makePanelUser(User::ROLE_SUPERADMIN);

    (new DemoSeeder)->run();
    (new DemoBusinessSeeder)->run();

    $november = PayrollPeriod::forMonth(2026, 11);
    expect($november->status)->toBe(PayrollPeriodStatus::Released)
        ->and(Payslip::query()->where('payroll_period_id', $november->id)->count())->toBeGreaterThanOrEqual(9);

    $trial = app(ReportBuilder::class)->trialBalance(CarbonImmutable::today());
    expect($trial['debit'])->toBe($trial['credit'])->toBeGreaterThan(850_000_000)
        ->and(Journal::query()->where('state', 'posted')->count())->toBeGreaterThanOrEqual(6);

    expect(Expenditure::query()->where('status', RequestStatus::Pending->value)->count())->toBe(1)
        ->and(Expenditure::query()->where('status', RequestStatus::Approved->value)->first()?->isRealized())->toBeTrue()
        ->and(Asset::query()->count())->toBe(3)
        ->and(AssetAssignment::query()->whereNull('returned_at')->whereNull('confirmed_at')->count())->toBe(1);

    // Approval berlapis diputuskan staf yang berhak, bukan superadmin.
    expect(User::query()->where('email', 'direktur@zetakarya.co.id')->exists())->toBeTrue();

    // Pelengkap: tidak ada menu yang kosong, dan aman dijalankan ulang tanpa data ganda.
    (new DemoExtrasSeeder)->run();
    (new DemoExtrasSeeder)->run();
    $approvedLoan = Loan::query()->where('status', RequestStatus::Approved->value)->first();
    expect(Holiday::query()->count())->toBe(count(DemoExtrasSeeder::HOLIDAYS_2026))
        ->and(Budget::query()->where('year', 2026)->count())->toBe(6)
        ->and(Loan::query()->count())->toBe(2)
        ->and($approvedLoan?->installments()->count())->toBe(3)
        ->and(Resignation::query()->where('status', RequestStatus::Pending->value)->count())->toBe(1)
        ->and(User::query()->where('email', 'like', '%zguard%')->exists())->toBeFalse();
});

it('only completes companies that hold the demo accounts', function () {
    $this->artisan('zguard:demo-data', ['tenant' => 'tidakada', '--lengkapi' => true])->assertFailed();
});

it('refuses to fill an unknown company', function () {
    $this->artisan('zguard:demo-data', ['tenant' => 'tidakada'])->assertFailed();
});
