<?php

namespace Database\Seeders;

use App\Domain\Payroll\LoanService;
use App\Domain\Requests\ResignationService;
use App\Enums\ExpenditureKind;
use App\Models\Budget;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Loan;
use App\Models\Resignation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\Concerns\ApprovesDemoRequests;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Notification;

/**
 * Pelengkap data peragaan: libur nasional, anggaran, kasbon, resign, serta patroli dan laporan pos,
 * supaya tidak ada menu yang kosong.
 * Aman dijalankan ulang (dipakai juga untuk melengkapi perusahaan peragaan yang sudah terisi).
 */
class DemoExtrasSeeder extends Seeder
{
    use ApprovesDemoRequests;

    /**
     * Hari libur nasional dan cuti bersama 2026 (SKB 3 Menteri).
     *
     * @var array<string, string>
     */
    public const HOLIDAYS_2026 = [
        '2026-01-01' => 'Tahun Baru 2026 Masehi',
        '2026-01-16' => 'Isra Mikraj Nabi Muhammad SAW',
        '2026-02-17' => 'Tahun Baru Imlek 2577 Kongzili',
        '2026-03-19' => 'Hari Suci Nyepi Tahun Baru Saka 1948',
        '2026-03-20' => 'Idulfitri 1447 Hijriah',
        '2026-03-21' => 'Idulfitri 1447 Hijriah',
        '2026-04-03' => 'Wafat Yesus Kristus',
        '2026-04-05' => 'Kebangkitan Yesus Kristus (Paskah)',
        '2026-05-01' => 'Hari Buruh Internasional',
        '2026-05-14' => 'Kenaikan Yesus Kristus',
        '2026-05-27' => 'Iduladha 1447 Hijriah',
        '2026-05-31' => 'Hari Raya Waisak 2570 BE',
        '2026-06-01' => 'Hari Lahir Pancasila',
        '2026-06-16' => 'Tahun Baru Islam 1448 Hijriah',
        '2026-08-17' => 'Hari Kemerdekaan Republik Indonesia',
        '2026-08-25' => 'Maulid Nabi Muhammad SAW',
        '2026-12-25' => 'Hari Raya Natal',
    ];

    /**
     * Anggaran tahunan per divisi (kode divisi => [OPEX, CAPEX]).
     *
     * @var array<string, array{0: int, 1: int}>
     */
    private const BUDGETS = [
        'HO' => [120_000_000, 60_000_000],
        'OPS' => [80_000_000, 40_000_000],
        'SS' => [150_000_000, 75_000_000],
    ];

    private User $admin;

    public function run(): void
    {
        Notification::fake();

        $this->admin = User::role(User::ROLE_SUPERADMIN)->orderBy('id')->firstOrFail();
        $today = CarbonImmutable::today();

        $this->holidays();
        $this->budgets($today->year);
        $this->loans();
        $this->resignation($today);
        $this->call(DemoPatrolSeeder::class);

        // Versi lama data peragaan memakai email dengan nama produk lama.
        User::query()->where('email', 'danru@zguard.local')->update(['email' => 'danru@zetakarya.co.id']);
    }

    private function holidays(): void
    {
        foreach (self::HOLIDAYS_2026 as $date => $name) {
            // whereDate: kolom tanggal tersimpan berbeda format di SQLite dan PostgreSQL.
            if (! Holiday::query()->whereDate('date', $date)->exists()) {
                Holiday::query()->create(['date' => $date, 'name' => $name]);
            }
        }
    }

    private function budgets(int $year): void
    {
        foreach (self::BUDGETS as $code => [$opex, $capex]) {
            $department = Department::query()->where('code', $code)->first();
            if ($department === null) {
                continue;
            }
            foreach ([[ExpenditureKind::Opex, $opex], [ExpenditureKind::Capex, $capex]] as [$kind, $amount]) {
                Budget::query()->firstOrCreate(
                    ['department_id' => $department->id, 'year' => $year, 'kind' => $kind->value],
                    ['amount' => $amount],
                );
            }
        }
    }

    private function loans(): void
    {
        if (Loan::query()->exists()) {
            return;
        }
        $service = app(LoanService::class);

        // Sudah disetujui: cicilan otomatis terpotong dari gaji mulai bulan depan.
        $rahmat = User::query()->where('nip', 'A0226')->first();
        if ($rahmat?->employee !== null) {
            $loan = $service->create($rahmat->employee, [
                'amount' => 1_500_000, 'tenor_months' => 3, 'reason' => 'Biaya daftar ulang sekolah anak',
            ], null, $rahmat);
            $this->approveAll($loan, $this->admin);
        }

        // Masih menunggu atasan: muncul di kotak Approval web dan aplikasi Danru.
        $udin = User::query()->where('nip', 'A0225')->first();
        if ($udin?->employee !== null) {
            $service->create($udin->employee, [
                'amount' => 800_000, 'tenor_months' => 2, 'reason' => 'Servis motor untuk berangkat ke pos',
            ], null, $udin);
        }
    }

    private function resignation(CarbonImmutable $today): void
    {
        if (Resignation::query()->exists()) {
            return;
        }
        $maliki = Employee::query()->where('nip', 'BA214')->first();
        $submitter = User::query()->where('nip', 'BA214')->first() ?? $this->admin;
        if ($maliki === null) {
            return;
        }

        app(ResignationService::class)->create($maliki, [
            'last_working_date' => $today->addDays(30)->toDateString(),
            'reason' => 'Melanjutkan kuliah di luar kota',
        ], null, $submitter);
    }
}
