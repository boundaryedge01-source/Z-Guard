<?php

namespace Database\Seeders;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalService;
use App\Domain\Assets\AssetService;
use App\Domain\Assets\DepreciationService;
use App\Domain\Assets\ExpenditureService;
use App\Domain\Ledger\JournalEntry;
use App\Domain\Ledger\LedgerService;
use App\Domain\Payroll\PayrollRunner;
use App\Domain\Payroll\PayrollService;
use App\Enums\ApprovalStepStatus;
use App\Enums\ExpenditureKind;
use App\Enums\PaymentMethod;
use App\Enums\PtkpStatus;
use App\Models\Account;
use App\Models\AssetCategory;
use App\Models\CostCenter;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\ExpenditureCategory;
use App\Models\OpeningBalance;
use App\Models\PayrollPeriod;
use App\Models\Position;
use App\Models\SalaryComponent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Notification;

/**
 * Data contoh lengkap untuk presentasi (setelah DemoSeeder): staf kantor, gaji bulan lalu yang sudah disetujui dan
 * dibayar, saldo awal, pendapatan, pengeluaran OPEX/CAPEX, aset beserta penyusutan, dan pengajuan yang masih menunggu.
 * Semua lewat service aplikasi, jadi jurnal, approval, dan log audit terbentuk seperti pemakaian sungguhan.
 * Bukan untuk perusahaan sungguhan: dipanggil lewat `php artisan zguard:demo-data`.
 */
class DemoBusinessSeeder extends Seeder
{
    private User $admin;

    public function run(): void
    {
        // Data contoh tidak perlu mengirim notifikasi (email/push) ke siapa pun.
        Notification::fake();

        $this->admin = User::role(User::ROLE_SUPERADMIN)->orderBy('id')->firstOrFail();
        $today = CarbonImmutable::today();
        $lastMonth = $today->subMonthNoOverflow()->startOfMonth();

        $staff = $this->officeStaff();
        $this->salaries();
        $this->openingBalance($today->year, $staff['finance']);
        $this->revenue($lastMonth, $today, $staff['finance']);
        $this->payroll($lastMonth, $staff['payroll']);
        $this->expenditures($today, $staff['finance']);
        $this->assets($today, $lastMonth);
    }

    /**
     * Akun kantor yang menyetujui pengajuan: HR, Payroll, Keuangan, dan Direktur.
     *
     * @return array{hr: User, payroll: User, finance: User, director: User}
     */
    private function officeStaff(): array
    {
        $headOffice = Employee::query()->where('nip', 'A1516')->firstOrFail();
        $make = function (string $nip, string $name, string $position, string $email, ?string $role) use ($headOffice): User {
            $employee = Employee::query()->firstOrCreate(['nip' => $nip], [
                'name' => $name,
                'nickname' => explode(' ', $name)[0],
                'department_id' => $headOffice->department_id,
                'position_id' => Position::query()->where('name', $position)->value('id'),
                'branch_id' => $headOffice->branch_id,
                'area_id' => $headOffice->area_id,
                'employment_status' => 'tetap',
                'join_date' => '2019-03-01',
            ]);
            $user = User::query()->firstOrCreate(['nip' => $nip], [
                'employee_id' => $employee->id,
                'name' => $name,
                'email' => $email,
                'password' => str()->password(20),
            ]);
            $user->assignRole(User::ROLE_PEGAWAI);
            if ($role !== null) {
                $user->assignRole($role);
            }

            return $user;
        };

        return [
            'hr' => $make('H0101', 'Sinta Maharani', 'HRD', 'hr@zetakarya.co.id', User::ROLE_ADMIN_HR),
            'payroll' => $make('H0102', 'Dewi Lestari', 'HRD', 'payroll@zetakarya.co.id', User::ROLE_ADMIN_PAYROLL),
            'finance' => $make('F0101', 'Rina Kartika', 'Ass. Manager', 'keuangan@zetakarya.co.id', User::ROLE_FINANCE),
            'director' => $make('D0001', 'Hendra Wijaya', 'Direktur', 'direktur@zetakarya.co.id', User::ROLE_SUPERVISOR),
        ];
    }

    private function salaries(): void
    {
        $component = fn (string $code): int => SalaryComponent::query()->where('code', $code)->value('id');
        $basic = [
            'Anggota' => 5_100_000, 'Custody ATM' => 5_400_000, 'Danru' => 6_200_000, 'HRD' => 7_500_000,
            'Ass. Manager' => 9_000_000, 'Branch Manager' => 12_000_000, 'Direktur' => 25_000_000,
        ];
        foreach ($basic as $name => $amount) {
            $position = Position::query()->where('name', $name)->first();
            if ($position === null || $position->salaryItems()->exists()) {
                continue;
            }
            $position->salaryItems()->create(['salary_component_id' => $component(SalaryComponent::GAPOK), 'amount' => $amount]);
            $position->salaryItems()->create(['salary_component_id' => $component('UANG_MAKAN'), 'amount' => 25_000]);
        }

        foreach (Employee::query()->get() as $employee) {
            EmployeePayrollProfile::query()->firstOrCreate(['employee_id' => $employee->id], [
                'ptkp_status' => $employee->id % 2 === 0 ? PtkpStatus::K1 : PtkpStatus::TK0,
            ]);
        }
    }

    private function openingBalance(int $year, User $finance): void
    {
        if (OpeningBalance::query()->where('year', $year)->exists()) {
            return;
        }
        OpeningBalance::query()->create(['year' => $year, 'account_id' => Account::system(Account::BANK)->id, 'debit' => 850_000_000, 'credit' => 0]);
        OpeningBalance::query()->create(['year' => $year, 'account_id' => Account::system(Account::OPENING_EQUITY)->id, 'debit' => 0, 'credit' => 850_000_000]);
        app(LedgerService::class)->postOpeningBalances($year, $finance);
    }

    private function revenue(CarbonImmutable $lastMonth, CarbonImmutable $today, User $finance): void
    {
        $ledger = app(LedgerService::class);
        $invoices = [
            [$lastMonth->addDays(9), 'Pembayaran jasa pengamanan Head Office', 186_000_000],
            [$lastMonth->addDays(14), 'Pembayaran jasa pengamanan & CIT Bank Serambi Nusantara', 142_500_000],
        ];
        if ($today->day > 10) {
            $invoices[] = [$today->startOfMonth()->addDays(9), 'Pembayaran jasa pengamanan Head Office', 186_000_000];
        }
        foreach ($invoices as [$date, $description, $amount]) {
            $ledger->post(
                JournalEntry::make($date, $description)
                    ->debit(Account::system(Account::BANK), $amount)
                    ->credit(Account::system(Account::SERVICE_REVENUE), $amount, CostCenter::general()),
                $finance,
            );
        }
    }

    /**
     * Gaji bulan lalu: dihitung, diajukan, disetujui berlapis, lalu dirilis (slip terbit, jurnal gaji terposting).
     */
    private function payroll(CarbonImmutable $month, User $payroll): void
    {
        $period = PayrollPeriod::forMonth($month->year, $month->month);
        if (! $period->status->isEditable()) {
            return;
        }
        app(PayrollRunner::class)->run($period, $payroll);
        $run = app(PayrollService::class)->submit($period, $payroll, 'Gaji '.$period->label());
        $this->approveAll($run);
        app(PayrollService::class)->release($period->refresh(), $payroll);
    }

    private function expenditures(CarbonImmutable $today, User $finance): void
    {
        $service = app(ExpenditureService::class);
        $rahmat = User::query()->where('nip', 'A0226')->firstOrFail();
        $udin = User::query()->where('nip', 'A0225')->firstOrFail();

        // OPEX yang sudah disetujui dan dibayar dari bank.
        $uniform = $service->create($rahmat->employee, [
            'expenditure_category_id' => $this->category(ExpenditureKind::Opex, 'Seragam')->id,
            'vendor' => 'Toko Seragam Jaya',
            'items' => [
                ['name' => 'Seragam PDL', 'qty' => 6, 'price' => 350_000],
                ['name' => 'Sepatu PDL', 'qty' => 2, 'price' => 400_000],
            ],
            'reason' => 'Seragam personel baru pos Cilandak',
        ], null, $rahmat);
        $this->approveAll($uniform);
        $service->realize($uniform->refresh(), 2_900_000, PaymentMethod::Paid, Account::system(Account::BANK), $today->subDays(3), $finance);

        // CAPEX yang masih menunggu atasan (Danru) — muncul di menu Approval aplikasi dan web admin.
        $service->create($udin->employee, [
            'expenditure_category_id' => $this->category(ExpenditureKind::Capex, 'Keamanan')->id,
            'vendor' => 'CV Radio Komunika',
            'items' => [
                ['name' => 'HT Motorola XiR P3688', 'qty' => 4, 'price' => 2_400_000],
                ['name' => 'Baterai cadangan', 'qty' => 4, 'price' => 350_000],
            ],
            'reason' => 'Penambahan HT untuk pos baru klien Cilandak',
        ], null, $udin);
    }

    private function assets(CarbonImmutable $today, CarbonImmutable $lastMonth): void
    {
        $service = app(AssetService::class);
        $bank = Account::system(Account::BANK);
        $security = AssetCategory::query()->where('name', 'like', 'Peralatan Keamanan%')->firstOrFail();
        $office = AssetCategory::query()->where('name', 'like', 'Peralatan Kantor%')->first() ?? $security;

        $radio = $service->register([
            'name' => 'HT Motorola XiR P3688', 'asset_category_id' => $security->id, 'serial_no' => 'HT-0001',
            'acquired_on' => $lastMonth->subMonthNoOverflow()->addDays(9)->toDateString(), 'cost' => 4_800_000, 'residual' => 0,
        ], $bank, $this->admin);
        $service->register([
            'name' => 'Laptop Admin HR', 'asset_category_id' => $office->id, 'serial_no' => 'LNV-8812',
            'acquired_on' => $lastMonth->addDays(1)->toDateString(), 'cost' => 9_600_000, 'residual' => 0,
        ], $bank, $this->admin);
        $service->register([
            'name' => 'CCTV Pos Depan', 'asset_category_id' => $security->id,
            'acquired_on' => $today->startOfMonth()->toDateString(), 'cost' => 3_200_000, 'residual' => 0,
        ], $bank, $this->admin);

        app(DepreciationService::class)->run($lastMonth->format('Y-m'), $this->admin);

        // Diserahkan ke anggota; konfirmasi terima dilakukan pegawai lewat aplikasi (menu Aset saya).
        $udin = Employee::query()->where('nip', 'A0225')->firstOrFail();
        $service->assign($radio->refresh(), $udin, 'Untuk pos gerbang utama', $this->admin);
    }

    /**
     * Setujui semua langkah yang tersisa oleh orang yang berhak (cadangan: superadmin).
     */
    private function approveAll(Model&Approvable $request): void
    {
        $approvals = app(ApprovalService::class);
        while ($step = $request->approvalSteps()->where('status', ApprovalStepStatus::Pending->value)->first()) {
            $approver = $approvals->approversFor($step)->first(fn (User $user): bool => ! $user->hasRole(User::ROLE_SUPERADMIN)) ?? $this->admin;
            $approvals->approve($request, $approver, 'Disetujui');
            $request->refresh();
        }
    }

    private function category(ExpenditureKind $kind, string $nameContains): ExpenditureCategory
    {
        return ExpenditureCategory::query()->where('kind', $kind->value)->where('name', 'like', "%{$nameContains}%")->first()
            ?? ExpenditureCategory::query()->where('kind', $kind->value)->orderBy('id')->firstOrFail();
    }
}
