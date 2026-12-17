<?php

use App\Domain\Approvals\ApprovalService;
use App\Domain\Ledger\JournalEntry;
use App\Domain\Ledger\LedgerService;
use App\Domain\Payroll\LoanService;
use App\Domain\Payroll\PayrollRunner;
use App\Domain\Payroll\PayrollService;
use App\Enums\ApproverType;
use App\Enums\AssetStatus;
use App\Enums\ExpenditureKind;
use App\Enums\JournalState;
use App\Enums\RequestType;
use App\Filament\Pages\Depreciation;
use App\Filament\Pages\FinancialReports;
use App\Filament\Pages\PayrollPayments;
use App\Filament\Resources\ApprovalFlows\Pages\EditApprovalFlow;
use App\Filament\Resources\Assets\Pages\CreateAsset;
use App\Filament\Resources\Assets\Pages\ViewAsset;
use App\Filament\Resources\Expenditures\Pages\CreateExpenditure;
use App\Filament\Resources\Expenditures\Pages\ViewExpenditure;
use App\Filament\Resources\FiscalPeriods\Pages\ManageFiscalPeriods;
use App\Filament\Resources\Journals\Pages\CreateJournal;
use App\Filament\Resources\Journals\Pages\ViewJournal;
use App\Filament\Resources\OpeningBalances\Pages\ManageOpeningBalances;
use App\Models\Account;
use App\Models\ApprovalFlow;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\CostCenter;
use App\Models\Expenditure;
use App\Models\ExpenditureCategory;
use App\Models\FiscalPeriod;
use App\Models\Journal;
use App\Models\Loan;
use App\Models\OpeningBalance;
use App\Models\PayrollPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2027-01-15 09:00:00');
    Notification::fake();
});

it('limits Keuangan menus to finance and superadmin', function () {
    $org = makeFinanceOrg();

    foreach (['/admin/journals', '/admin/accounts', '/admin/financial-reports', '/admin/payroll-payments', '/admin/opening-balances'] as $url) {
        $this->actingAs($org->finance)->get($url)->assertOk();
        $this->actingAs($org->hr)->get($url)->assertForbidden();
        $this->actingAs($org->supervisor)->get($url)->assertForbidden();
        $this->actingAs($org->payroll)->get($url)->assertForbidden();
    }

    // Admin HR (GA) boleh mengelola aset; Keuangan tidak melihat rincian gaji maupun pengajuan cuti.
    $this->actingAs($org->hr)->get('/admin/assets')->assertOk();
    $this->actingAs($org->finance)->get('/admin/payroll-periods')->assertForbidden();
    $this->actingAs($org->finance)->get('/admin/leave-requests')->assertForbidden();
    $this->actingAs($org->finance)->get('/admin/expenditures')->assertOk();
});

it('creates a manual journal from the web and posts it after approval', function () {
    $org = makeFinanceOrg();
    $this->actingAs($org->finance);

    Livewire::test(CreateJournal::class)
        ->fillForm([
            'date' => '2027-01-12',
            'description' => 'Tagihan jasa pengamanan Januari',
            'lines' => [
                ['account_id' => accountId(Account::TRADE_RECEIVABLE), 'debit' => 25_000_000, 'credit' => null],
                ['account_id' => accountId(Account::SERVICE_REVENUE), 'debit' => null, 'credit' => 25_000_000, 'cost_center_id' => CostCenter::general()->id],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $journal = Journal::query()->where('source_type', Journal::SOURCE_MANUAL)->firstOrFail();
    expect($journal->state)->toBe(JournalState::Draft);

    Livewire::test(ViewJournal::class, ['record' => $journal->getRouteKey()])->assertActionHidden('approve');

    $this->actingAs(makePanelUser(User::ROLE_FINANCE));
    Livewire::test(ViewJournal::class, ['record' => $journal->getRouteKey()])->callAction('approve')->assertHasNoActionErrors();

    // Direktur dengan akses panel (role supervisor) membuka jurnal dari kotak masuk, tanpa daftar jurnal.
    $org->director->assignRole(User::ROLE_SUPERVISOR);
    $this->actingAs($org->director);
    $this->get("/admin/journals/{$journal->id}")->assertOk();
    $this->get('/admin/journals')->assertForbidden();
    Livewire::test(ViewJournal::class, ['record' => $journal->getRouteKey()])->callAction('approve')->assertHasNoActionErrors();
    expect($journal->refresh()->state)->toBe(JournalState::Posted);

    $this->actingAs($org->finance);
    Livewire::test(ViewJournal::class, ['record' => $journal->getRouteKey()])
        ->assertSee('JU-2027-000001')
        ->callAction('void', data: ['reason' => 'Salah klien'])
        ->assertHasNoActionErrors();
    expect($journal->refresh()->state)->toBe(JournalState::Void);

    Livewire::test(CreateJournal::class)
        ->fillForm([
            'date' => '2027-01-12',
            'description' => 'Tidak seimbang',
            'lines' => [
                ['account_id' => accountId(Account::BANK), 'debit' => 100],
                ['account_id' => accountId(Account::CASH), 'credit' => 90],
            ],
        ])
        ->call('create');
    expect(Journal::query()->where('state', JournalState::Draft->value)->count())->toBe(0);
});

it('shows every financial report and exports it', function () {
    $org = makeFinanceOrg();
    app(LedgerService::class)->post(JournalEntry::make(CarbonImmutable::parse('2027-01-10'), 'Pendapatan jasa Januari')
        ->debit(Account::system(Account::BANK), 30_000_000)
        ->credit(Account::system(Account::SERVICE_REVENUE), 30_000_000, CostCenter::general()));
    $this->actingAs($org->finance);

    Livewire::test(FinancialReports::class)
        ->assertSee('Neraca Saldo')
        ->assertSee('30.000.000')
        ->set('report', 'profit_loss')
        ->assertSee('LABA BERSIH')
        ->set('report', 'balance_sheet')
        ->assertSee('Total aset')
        ->set('report', 'general_ledger')
        ->assertSee('Pendapatan jasa Januari')
        ->callAction('export')
        ->assertFileDownloaded();
});

it('handles opening balances, fiscal periods, and depreciation from the web', function () {
    $org = makeFinanceOrg();
    $this->actingAs($org->finance);

    Livewire::test(ManageOpeningBalances::class)
        ->callAction('create', data: ['year' => 2027, 'account_id' => accountId(Account::BANK), 'debit' => 10_000_000, 'credit' => 0])
        ->callAction('create', data: ['year' => 2027, 'account_id' => accountId(Account::RETAINED_EARNINGS), 'debit' => 0, 'credit' => 10_000_000])
        ->callAction('post', data: ['year' => 2027])
        ->assertHasNoActionErrors();
    expect(Journal::query()->where('source_key', 'opening:2027')->exists())->toBeTrue()
        ->and(OpeningBalance::query()->count())->toBe(2);

    Livewire::test(ManageFiscalPeriods::class)
        ->callAction('generate', data: ['year' => 2028])
        ->assertHasNoActionErrors();
    expect(FiscalPeriod::query()->where('year', 2028)->count())->toBe(12);

    $category = AssetCategory::query()->where('name', 'Peralatan Kantor & Komputer')->firstOrFail();
    Livewire::test(CreateAsset::class)
        ->fillForm(['name' => 'Laptop admin', 'asset_category_id' => $category->id, 'acquired_on' => '2026-12-10', 'cost' => 9_600_000, 'residual' => 0, 'funded_from' => accountId(Account::BANK)])
        ->call('create')
        ->assertHasNoFormErrors();
    $asset = Asset::query()->where('name', 'Laptop admin')->firstOrFail();
    expect($asset->journal_id)->not->toBeNull();

    Livewire::test(Depreciation::class)
        ->callAction('run', data: ['period' => '2026-12'])
        ->assertHasNoActionErrors()
        ->assertSee('Desember 2026');
    expect($asset->depreciations()->count())->toBe(1);

    $this->get('/admin/asset-labels?ids='.$asset->id)->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('realises an expenditure and manages the resulting asset from the web', function () {
    $org = makeFinanceOrg();
    $this->actingAs($org->hr);
    $category = ExpenditureCategory::query()->where('kind', ExpenditureKind::Capex->value)->orderBy('id')->firstOrFail();

    Livewire::test(CreateExpenditure::class)
        ->fillForm([
            'employee_id' => $org->employee->employee_id,
            'expenditure_category_id' => $category->id,
            'vendor' => 'Toko Komputer',
            'items' => [['name' => 'Printer', 'qty' => 1, 'price' => 3_000_000]],
            'reason' => 'Printer kantor rusak',
        ])
        ->call('create')
        ->assertHasNoFormErrors();
    $expenditure = Expenditure::query()->firstOrFail();
    expect($expenditure->amount)->toBe(3_000_000)->and($expenditure->approvalSteps()->count())->toBe(3);

    foreach ([$org->supervisor, $org->finance, $org->director] as $approver) {
        app(ApprovalService::class)->approve($expenditure, $approver);
    }

    $this->actingAs($org->finance);
    Livewire::test(ViewExpenditure::class, ['record' => $expenditure->getRouteKey()])
        ->assertSee('Anggaran divisi')
        ->callAction('realize', data: ['actual_amount' => 2_900_000, 'date' => '2027-01-14', 'payment_method' => 'paid', 'paid_from_account_id' => accountId(Account::BANK)])
        ->assertHasNoActionErrors();
    expect($expenditure->refresh()->isRealized())->toBeTrue();

    $asset = $expenditure->assets()->firstOrFail();
    $this->actingAs($org->hr);
    Livewire::test(ViewAsset::class, ['record' => $asset->getRouteKey()])
        ->callAction('receive', data: ['date' => '2027-01-15'])
        ->assertHasNoActionErrors()
        ->callAction('assign', data: ['employee_id' => $org->peer->employee_id, 'note' => 'Untuk pos depan'])
        ->assertHasNoActionErrors();
    expect($asset->refresh()->status)->toBe(AssetStatus::Assigned)->and($asset->cost)->toBe(2_900_000);

    $this->actingAs($org->finance);
    Livewire::test(ViewAsset::class, ['record' => $asset->getRouteKey()])
        ->callAction('return', data: ['broken' => false])
        ->callAction('dispose', data: ['date' => '2027-01-20', 'type' => 'scrapped', 'proceeds' => 0])
        ->assertHasNoActionErrors();
    expect($asset->refresh()->status)->toBe(AssetStatus::Disposed);
});

it('posts payroll payments and loan disbursements from the finance page', function () {
    $this->travelTo('2027-01-04 09:00:00');
    $org = makeFinanceOrg();
    $period = PayrollPeriod::forMonth(2026, 12);
    app(PayrollRunner::class)->run($period, $org->payroll);
    $run = app(PayrollService::class)->submit($period, $org->payroll);
    app(ApprovalService::class)->approve($run, $org->hr);
    app(ApprovalService::class)->approve($run, $org->director);
    app(PayrollService::class)->release($period->refresh(), $org->payroll);
    $loan = app(LoanService::class)->create($org->peer->employee, ['amount' => 600_000, 'tenor_months' => 2, 'reason' => 'Darurat'], null, $org->peer);
    app(ApprovalService::class)->approve($loan, $org->supervisor);
    app(ApprovalService::class)->approve($loan, $org->hr);

    $this->actingAs($org->finance);
    Livewire::test(PayrollPayments::class)
        ->assertSee('Desember 2026')
        ->assertTableActionHidden('post', $period)
        ->callTableAction('paid', $period, data: ['account_id' => accountId(Account::BANK), 'date' => '2027-01-04'])
        ->assertHasNoTableActionErrors()
        ->callTableAction('remit_pph21', $period, data: ['account_id' => accountId(Account::BANK), 'date' => '2027-01-10'])
        ->assertHasNoTableActionErrors();
    Livewire::test(PayrollPayments::class)
        ->callAction('disburse_loan', data: ['loan_id' => $loan->id, 'account_id' => accountId(Account::CASH), 'date' => '2027-01-04'])
        ->assertHasNoActionErrors();

    expect(Journal::query()->where('source_key', Journal::SOURCE_SALARY_PAID.':'.$period->id)->exists())->toBeTrue()
        ->and(Journal::query()->where('source_key', Journal::SOURCE_LOAN.':'.Loan::query()->firstOrFail()->id)->exists())->toBeTrue();
});

it('saves amount and kind conditions on expenditure approval steps', function () {
    $org = makeFinanceOrg();
    $this->actingAs(makePanelUser(User::ROLE_SUPERADMIN));
    $flow = ApprovalFlow::query()->where('request_type', RequestType::Expenditure->value)->firstOrFail();

    $this->get("/admin/approval-flows/{$flow->id}/edit")->assertOk()->assertSee('Nominal minimal');

    $steps = $flow->steps;
    expect($steps)->toHaveCount(4)
        ->and($steps[2]->conditionLabel())->toBe('OPEX, ≥ Rp 5.000.001')
        ->and($steps[3]->conditionLabel())->toBe('CAPEX');

    Livewire::test(EditApprovalFlow::class, ['record' => $flow->getRouteKey()])
        ->assertFormSet(['request_type' => RequestType::Expenditure->value])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($flow->steps()->where('approver_type', ApproverType::Position->value)->where('min_amount', 5_000_001)->exists())->toBeTrue();
});
