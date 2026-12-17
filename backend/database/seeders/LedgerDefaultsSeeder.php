<?php

namespace Database\Seeders;

use App\Enums\AccountType;
use App\Enums\ApproverType;
use App\Enums\DepreciationMethod;
use App\Enums\ExpenditureKind;
use App\Enums\RequestType;
use App\Models\Account;
use App\Models\ApprovalFlow;
use App\Models\AssetCategory;
use App\Models\CostCenter;
use App\Models\ExpenditureCategory;
use App\Models\FiscalPeriod;
use App\Models\Position;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Bagan akun bawaan perusahaan jasa pengamanan/outsourcing, periode buku tahun berjalan, kategori aset (acuan
 * PMK 72/2023) & pengeluaran, serta alur approval pengeluaran dan jurnal manual.
 * Hanya menambah yang belum ada, sehingga ubahan Keuangan tidak tertimpa. Mohon diperiksa akuntan.
 */
class LedgerDefaultsSeeder extends Seeder
{
    /** Batas OPEX yang perlu persetujuan Direktur (lebih dari Rp5 juta). */
    public const OPEX_DIRECTOR_THRESHOLD = 5_000_001;

    /**
     * [kode, nama, tipe, induk, system_key, saldo normal khusus]
     *
     * @var list<array{0: string, 1: string, 2: AccountType, 3: ?string, 4?: ?string, 5?: ?string}>
     */
    private const ACCOUNTS = [
        ['1000', 'Aset', AccountType::Asset, null],
        ['1100', 'Aset Lancar', AccountType::Asset, '1000'],
        ['1101', 'Kas', AccountType::Asset, '1100', Account::CASH],
        ['1102', 'Bank', AccountType::Asset, '1100', Account::BANK],
        ['1103', 'Piutang Usaha', AccountType::Asset, '1100', Account::TRADE_RECEIVABLE],
        ['1104', 'Piutang Karyawan (Kasbon)', AccountType::Asset, '1100', Account::EMPLOYEE_RECEIVABLE],
        ['1105', 'Uang Muka & Biaya Dibayar di Muka', AccountType::Asset, '1100'],
        ['1106', 'PPN Masukan', AccountType::Asset, '1100'],
        ['1200', 'Aset Tetap', AccountType::Asset, '1000'],
        ['1201', 'Tanah', AccountType::Asset, '1200'],
        ['1202', 'Bangunan', AccountType::Asset, '1200'],
        ['1203', 'Kendaraan', AccountType::Asset, '1200'],
        ['1204', 'Peralatan Keamanan (HT, CCTV, Metal Detector)', AccountType::Asset, '1200'],
        ['1205', 'Peralatan Kantor & Komputer', AccountType::Asset, '1200', Account::FIXED_ASSET],
        ['1209', 'Akumulasi Penyusutan Aset Tetap', AccountType::Asset, '1200', Account::ACCUMULATED_DEPRECIATION, 'credit'],
        ['2000', 'Kewajiban', AccountType::Liability, null],
        ['2101', 'Utang Usaha', AccountType::Liability, '2000', Account::TRADE_PAYABLE],
        ['2102', 'Utang Gaji', AccountType::Liability, '2000', Account::SALARY_PAYABLE],
        ['2103', 'Utang BPJS', AccountType::Liability, '2000', Account::BPJS_PAYABLE],
        ['2104', 'Utang PPh 21', AccountType::Liability, '2000', Account::PPH21_PAYABLE],
        ['2105', 'Utang Potongan Gaji Lainnya', AccountType::Liability, '2000', Account::OTHER_PAYROLL_PAYABLE],
        ['2106', 'PPN Keluaran', AccountType::Liability, '2000'],
        ['2107', 'Biaya Masih Harus Dibayar', AccountType::Liability, '2000'],
        ['3000', 'Ekuitas', AccountType::Equity, null],
        ['3101', 'Modal Disetor', AccountType::Equity, '3000'],
        ['3102', 'Laba Ditahan', AccountType::Equity, '3000', Account::RETAINED_EARNINGS],
        ['3103', 'Laba Tahun Berjalan', AccountType::Equity, '3000', Account::CURRENT_EARNINGS],
        ['3104', 'Ekuitas Saldo Awal', AccountType::Equity, '3000', Account::OPENING_EQUITY],
        ['4000', 'Pendapatan', AccountType::Revenue, null],
        ['4101', 'Pendapatan Jasa Pengamanan', AccountType::Revenue, '4000', Account::SERVICE_REVENUE],
        ['4102', 'Pendapatan Jasa Outsourcing Lainnya', AccountType::Revenue, '4000'],
        ['4201', 'Pendapatan Lain-lain', AccountType::Revenue, '4000'],
        ['5000', 'Beban Pokok Jasa', AccountType::Expense, null],
        ['5101', 'Beban Gaji & Tunjangan', AccountType::Expense, '5000', Account::SALARY_EXPENSE],
        ['5102', 'Beban BPJS Perusahaan', AccountType::Expense, '5000', Account::BPJS_EXPENSE],
        ['5103', 'Beban Seragam & Perlengkapan Personel', AccountType::Expense, '5000'],
        ['5104', 'Beban Pelatihan Personel', AccountType::Expense, '5000'],
        ['6000', 'Beban Operasional', AccountType::Expense, null],
        ['6101', 'Beban Operasional Kantor', AccountType::Expense, '6000', Account::OPERATING_EXPENSE],
        ['6102', 'Beban Sewa', AccountType::Expense, '6000'],
        ['6103', 'Beban Listrik, Air & Internet', AccountType::Expense, '6000'],
        ['6104', 'Beban Transportasi & Perjalanan', AccountType::Expense, '6000'],
        ['6105', 'Beban Perbaikan & Pemeliharaan', AccountType::Expense, '6000'],
        ['6106', 'Beban ATK & Cetak', AccountType::Expense, '6000'],
        ['6107', 'Beban Penyusutan', AccountType::Expense, '6000', Account::DEPRECIATION_EXPENSE],
        ['6108', 'Beban Perizinan & Legal', AccountType::Expense, '6000'],
        ['6109', 'Beban Bank & Administrasi', AccountType::Expense, '6000'],
        ['7000', 'Pendapatan & Beban Lain', AccountType::Expense, null],
        ['7101', 'Laba/Rugi Pelepasan Aset', AccountType::Expense, '7000', Account::DISPOSAL_GAIN_LOSS],
    ];

    /**
     * [nama, kelompok pajak, metode, masa manfaat (bulan), akun aset]
     *
     * @var list<array{0: string, 1: string, 2: DepreciationMethod, 3: int, 4: string}>
     */
    private const ASSET_CATEGORIES = [
        ['Peralatan Kantor & Komputer', 'Kelompok 1 (4 tahun)', DepreciationMethod::StraightLine, 48, '1205'],
        ['Peralatan Keamanan (HT, CCTV, Metal Detector)', 'Kelompok 1 (4 tahun)', DepreciationMethod::StraightLine, 48, '1204'],
        ['Kendaraan Roda 2', 'Kelompok 1 (4 tahun)', DepreciationMethod::StraightLine, 48, '1203'],
        ['Kendaraan Roda 4', 'Kelompok 2 (8 tahun)', DepreciationMethod::StraightLine, 96, '1203'],
        ['Bangunan Permanen', 'Bangunan permanen (20 tahun)', DepreciationMethod::StraightLine, 240, '1202'],
        ['Tanah', 'Tidak disusutkan', DepreciationMethod::None, 0, '1201'],
    ];

    /**
     * Kategori pengeluaran OPEX: [nama, akun beban].
     *
     * @var list<array{0: string, 1: string}>
     */
    private const OPEX_CATEGORIES = [
        ['Seragam & perlengkapan personel', '5103'],
        ['Pelatihan personel', '5104'],
        ['ATK & cetak', '6106'],
        ['Perbaikan & pemeliharaan', '6105'],
        ['Transportasi & perjalanan dinas', '6104'],
        ['Listrik, air & internet', '6103'],
        ['Sewa', '6102'],
        ['Perizinan & legal', '6108'],
        ['Operasional kantor lainnya', '6101'],
    ];

    public function run(): void
    {
        $this->seedAccounts();
        $this->seedFiscalPeriods((int) now()->year);
        CostCenter::general();
        $this->seedCategories();
        $this->seedApprovalFlows();
    }

    private function seedAccounts(): void
    {
        $ids = [];
        foreach (self::ACCOUNTS as $row) {
            [$code, $name, $type, $parent] = $row;
            $headers = array_filter(self::ACCOUNTS, fn (array $other): bool => $other[3] === $code);

            $account = Account::query()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'type' => $type,
                'normal_balance' => $row[5] ?? $type->normalBalance(),
                'parent_id' => $parent !== null ? ($ids[$parent] ?? null) : null,
                'is_postable' => $headers === [],
                'system_key' => isset($row[4]) && ! Account::query()->where('system_key', $row[4])->exists() ? $row[4] : null,
            ]);
            $ids[$code] = $account->id;
        }
    }

    public function seedFiscalPeriods(int $year): void
    {
        for ($month = 1; $month <= 12; $month++) {
            FiscalPeriod::query()->firstOrCreate(['year' => $year, 'month' => $month]);
        }
    }

    private function seedCategories(): void
    {
        $account = fn (string $code): ?int => Account::query()->where('code', $code)->value('id');
        $accumulated = Account::query()->where('system_key', Account::ACCUMULATED_DEPRECIATION)->value('id');
        $expense = Account::query()->where('system_key', Account::DEPRECIATION_EXPENSE)->value('id');

        if (AssetCategory::query()->doesntExist() && $accumulated !== null && $expense !== null) {
            foreach (self::ASSET_CATEGORIES as [$name, $group, $method, $months, $assetCode]) {
                $category = AssetCategory::query()->create([
                    'name' => $name,
                    'tax_group' => $group,
                    'method' => $method,
                    'useful_life_months' => $months,
                    'asset_account_id' => $account($assetCode),
                    'accumulated_account_id' => $accumulated,
                    'expense_account_id' => $expense,
                ]);

                if ($method !== DepreciationMethod::None) {
                    ExpenditureCategory::query()->create([
                        'name' => 'Pembelian '.mb_strtolower($name),
                        'kind' => ExpenditureKind::Capex,
                        'asset_category_id' => $category->id,
                    ]);
                }
            }
        }

        if (ExpenditureCategory::query()->where('kind', ExpenditureKind::Opex->value)->doesntExist()) {
            foreach (self::OPEX_CATEGORIES as [$name, $code]) {
                ExpenditureCategory::query()->create([
                    'name' => ucfirst($name),
                    'kind' => ExpenditureKind::Opex,
                    'account_id' => $account($code),
                ]);
            }
        }
    }

    /**
     * Pengeluaran: OPEX ≤ Rp5 jt Atasan → Keuangan; OPEX > Rp5 jt dan CAPEX ditambah Direktur.
     * Jurnal manual: Keuangan → Direktur. Batas nominal bisa diubah di menu Alur Approval.
     */
    private function seedApprovalFlows(): void
    {
        $director = Position::query()->firstOrCreate(['name' => 'Direktur'], ['level' => 6]);
        $supervisor = ['approver_type' => ApproverType::Supervisor];
        $finance = ['approver_type' => ApproverType::Role, 'role_name' => User::ROLE_FINANCE];
        $directorStep = ['approver_type' => ApproverType::Position, 'position_id' => $director->id, 'same_department' => false];

        $flows = [
            [RequestType::Expenditure, 'Pengeluaran: atasan, keuangan, direktur (OPEX > Rp5 jt & CAPEX)', [
                $supervisor,
                $finance,
                [...$directorStep, 'kind' => ExpenditureKind::Opex, 'min_amount' => self::OPEX_DIRECTOR_THRESHOLD],
                [...$directorStep, 'kind' => ExpenditureKind::Capex],
            ]],
            [RequestType::Journal, 'Jurnal manual: keuangan lalu direktur', [$finance, $directorStep]],
        ];

        foreach ($flows as [$type, $name, $steps]) {
            $flow = ApprovalFlow::query()->firstOrCreate(
                ['request_type' => $type->value, 'department_id' => null],
                ['name' => $name, 'is_active' => true],
            );

            if (! $flow->wasRecentlyCreated) {
                continue;
            }

            foreach ($steps as $index => $step) {
                $flow->steps()->create([...$step, 'sequence' => $index + 1]);
            }
        }
    }
}
