<?php

use App\Domain\Approvals\ApprovalService;
use App\Domain\Assets\AssetService;
use App\Domain\Assets\DepreciationService;
use App\Domain\Assets\ExpenditureService;
use App\Domain\Ledger\LedgerException;
use App\Domain\Ledger\ReportBuilder;
use App\Enums\AssetStatus;
use App\Enums\DisposalType;
use App\Enums\ExpenditureKind;
use App\Enums\PaymentMethod;
use App\Enums\RequestStatus;
use App\Models\Account;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Budget;
use App\Models\Expenditure;
use App\Models\ExpenditureCategory;
use App\Notifications\AssetAssigned;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

function category(ExpenditureKind $kind, ?string $name = null): ExpenditureCategory
{
    return ExpenditureCategory::query()->where('kind', $kind->value)
        ->when($name !== null, fn ($query) => $query->where('name', $name))
        ->orderBy('id')->firstOrFail();
}

/**
 * @param  list<array{name: string, qty: int, price: int}>  $items
 */
function submitExpenditure(object $org, ExpenditureKind $kind, array $items, ?string $categoryName = null): Expenditure
{
    return app(ExpenditureService::class)->create($org->employee->employee, [
        'expenditure_category_id' => category($kind, $categoryName)->id,
        'items' => $items,
        'reason' => 'Kebutuhan pos jaga',
        'vendor' => 'Toko Sentosa',
    ], null, $org->employee);
}

beforeEach(function () {
    $this->travelTo('2027-01-15 09:00:00');
    Notification::fake();
});

it('picks approval steps by amount and kind', function () {
    $org = makeFinanceOrg();

    $small = submitExpenditure($org, ExpenditureKind::Opex, [['name' => 'ATK', 'qty' => 10, 'price' => 300_000]]);
    $large = submitExpenditure($org, ExpenditureKind::Opex, [['name' => 'Seragam', 'qty' => 40, 'price' => 200_000]]);
    $capex = submitExpenditure($org, ExpenditureKind::Capex, [['name' => 'HT Motorola', 'qty' => 2, 'price' => 1_500_000]]);

    expect($small->amount)->toBe(3_000_000)
        ->and($small->approvalSteps()->count())->toBe(2)
        ->and($large->amount)->toBe(8_000_000)
        ->and($large->approvalSteps()->count())->toBe(3)
        ->and($capex->approvalSteps()->count())->toBe(3)
        ->and($capex->approvalSteps()->pluck('label')->last())->toBe('Jabatan Direktur');

    // Tanpa akun Keuangan sama sekali, langkah itu dilewati dan konfirmasi cadangan jatuh ke Keuangan, bukan HR.
    $org->finance->delete();
    app(ApprovalService::class)->approve($small, $org->supervisor);
    expect($small->refresh()->status)->toBe(RequestStatus::Pending)
        ->and($small->approvalSteps()->where('status', 'pending')->value('label'))->toBe('Konfirmasi Keuangan');
});

it('realises an approved OPEX into an expense journal with a budget warning', function () {
    $org = makeFinanceOrg();
    Budget::query()->create(['department_id' => $org->department->id, 'year' => 2027, 'kind' => ExpenditureKind::Opex, 'amount' => 5_000_000]);

    $expenditure = submitExpenditure($org, ExpenditureKind::Opex, [['name' => 'Seragam PDL', 'qty' => 30, 'price' => 200_000]], 'Seragam & perlengkapan personel');
    expect(app(ExpenditureService::class)->budgetWarning($expenditure))->toContain('Melebihi anggaran divisi sebesar Rp 1.000.000');

    foreach ([$org->supervisor, $org->finance, $org->director] as $approver) {
        app(ApprovalService::class)->approve($expenditure, $approver);
    }
    expect($expenditure->refresh()->status)->toBe(RequestStatus::Approved);

    $journal = app(ExpenditureService::class)->realize($expenditure, 5_800_000, PaymentMethod::Paid, Account::system(Account::BANK), CarbonImmutable::parse('2027-01-20'), $org->finance);

    expect($journal->lines->firstWhere('debit', '>', 0)->account->code)->toBe('5103')
        ->and($journal->lines->firstWhere('account_id', accountId(Account::BANK))->credit)->toBe(5_800_000)
        ->and($expenditure->refresh()->isRealized())->toBeTrue()
        ->and(fn () => app(ExpenditureService::class)->realize($expenditure, 1, PaymentMethod::Payable, null, CarbonImmutable::parse('2027-01-20'), $org->finance))
        ->toThrow(LedgerException::class, 'sudah direalisasikan');

    $pl = app(ReportBuilder::class)->profitAndLoss(CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-01-31'), $expenditure->cost_center_id);
    expect($pl['total_expense'])->toBe(5_800_000);

    $raw = DB::table('expenditures')->where('id', $expenditure->id)->first();
    expect(is_numeric($raw->amount))->toBeFalse()->and($raw->items)->not->toContain('Seragam');
});

it('turns CAPEX into assets that are received, depreciated, assigned, and disposed', function () {
    $org = makeFinanceOrg();
    $expenditure = submitExpenditure($org, ExpenditureKind::Capex, [['name' => 'HT Motorola', 'qty' => 2, 'price' => 2_400_000]], 'Pembelian Peralatan Keamanan (HT, CCTV, Metal Detector)');
    foreach ([$org->supervisor, $org->finance, $org->director] as $approver) {
        app(ApprovalService::class)->approve($expenditure, $approver);
    }

    $assets = Asset::query()->where('expenditure_id', $expenditure->id)->orderBy('id')->get();
    expect($assets)->toHaveCount(2)
        ->and($assets->first()->status)->toBe(AssetStatus::PendingReceipt)
        ->and($assets->first()->code)->toBe('AST-2027-0001');

    // Belum direalisasi: aset belum bisa diterima.
    expect(fn () => app(AssetService::class)->receive($assets->first(), CarbonImmutable::parse('2027-01-20'), $org->finance))
        ->toThrow(LedgerException::class, 'realisasi');

    app(ExpenditureService::class)->realize($expenditure, 4_700_000, PaymentMethod::Payable, null, CarbonImmutable::parse('2027-01-18'), $org->finance);
    $assets = $assets->map->refresh();
    expect($assets->sum('cost'))->toBe(4_700_000)
        ->and($assets->first()->cost)->toBe(2_350_000);

    $asset = $assets->first();
    app(AssetService::class)->receive($asset, CarbonImmutable::parse('2027-01-20'), $org->finance);
    expect($asset->refresh()->status)->toBe(AssetStatus::Active);

    // Penyusutan Januari: 2.350.000 / 48 bulan, hanya aset yang sudah diterima.
    $journal = app(DepreciationService::class)->run('2027-01', $org->finance);
    expect($journal->lines->firstWhere('account_id', accountId(Account::DEPRECIATION_EXPENSE))->debit)->toBe(intdiv(2_350_000, 48))
        ->and(fn () => app(DepreciationService::class)->run('2027-01'))->toThrow(LedgerException::class, 'sudah diposting')
        ->and(fn () => app(DepreciationService::class)->run('2027-03'))->toThrow(LedgerException::class, 'belum berjalan');

    $assignment = app(AssetService::class)->assign($asset->refresh(), $org->employee->employee, 'Untuk pos gerbang', $org->hr);
    Notification::assertSentTo($org->employee, AssetAssigned::class);
    expect($asset->refresh()->status)->toBe(AssetStatus::Assigned)
        ->and(fn () => app(AssetService::class)->confirm($assignment, $org->peer, 'Pixel'))->toThrow(LedgerException::class, 'bukan untuk Anda');

    app(AssetService::class)->confirm($assignment, $org->employee, 'Samsung A15');
    expect($assignment->refresh()->confirmed_at)->not->toBeNull();

    app(AssetService::class)->returnAsset($asset->refresh(), broken: false, note: 'Kembali utuh', actor: $org->hr);
    expect($asset->refresh()->status)->toBe(AssetStatus::Active);

    $this->travelTo('2027-02-10 09:00:00');
    $disposal = app(AssetService::class)->dispose($asset->refresh(), CarbonImmutable::parse('2027-02-10'), DisposalType::Sold, 2_000_000, Account::system(Account::CASH), null, $org->finance);
    $bookValue = 2_350_000 - intdiv(2_350_000, 48);

    expect($asset->refresh()->status)->toBe(AssetStatus::Disposed)
        ->and($disposal->totalDebit())->toBe($disposal->totalCredit())
        ->and($disposal->lines->firstWhere('account_id', accountId(Account::DISPOSAL_GAIN_LOSS))->debit)->toBe($bookValue - 2_000_000);

    $tb = app(ReportBuilder::class)->trialBalance(CarbonImmutable::parse('2027-02-28'));
    expect($tb['debit'])->toBe($tb['credit']);
});

it('registers an existing asset with an optional acquisition journal', function () {
    $org = makeFinanceOrg();
    $category = AssetCategory::query()->where('name', 'Kendaraan Roda 4')->firstOrFail();

    $asset = app(AssetService::class)->register([
        'name' => 'Mobil patroli',
        'asset_category_id' => $category->id,
        'acquired_on' => '2027-01-05',
        'cost' => 240_000_000,
        'residual' => 0,
    ], Account::system(Account::BANK), $org->finance);

    expect($asset->status)->toBe(AssetStatus::Active)
        ->and($asset->journal_id)->not->toBeNull()
        ->and(app(DepreciationService::class)->run('2027-01')->lines->firstWhere('account_id', accountId(Account::DEPRECIATION_EXPENSE))->debit)->toBe(2_500_000);
});
