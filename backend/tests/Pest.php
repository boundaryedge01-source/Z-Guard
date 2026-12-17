<?php

use App\Enums\PtkpStatus;
use App\Models\Account;
use App\Models\Area;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\Position;
use App\Models\SalaryComponent;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\ApprovalFlowSeeder;
use Database\Seeders\LedgerDefaultsSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\PayrollDefaultsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Buat pegawai aktif dengan akun login, area (radius 100 m), dan shift Office Hour 08:00-17:30.
 */
function makeEmployeeUser(array $shiftAttributes = []): User
{
    (new RoleSeeder)->run();

    $area = Area::factory()->create([
        'latitude' => -6.2915,
        'longitude' => 106.8075,
        'radius_m' => 100,
    ]);
    $shift = Shift::factory()->create($shiftAttributes);
    $area->shifts()->attach($shift);

    $employee = Employee::factory()->create(['area_id' => $area->id, 'nip' => 'A0225']);

    $user = User::factory()->create([
        'employee_id' => $employee->id,
        'nip' => 'A0225',
        'email' => null,
        'password' => 'rahasia123',
    ]);
    $user->assignRole(User::ROLE_PEGAWAI);

    return $user;
}

/**
 * @return array<string, mixed>
 */
function attendancePayload(array $overrides = []): array
{
    return array_merge([
        'latitude' => -6.29155,
        'longitude' => 106.80755,
        'is_mock_location' => false,
        'photo' => UploadedFile::fake()->image('selfie.jpg', 640, 480),
    ], $overrides);
}

/**
 * Akun web admin dengan role tertentu. Supervisor dapat dihubungkan ke data pegawainya.
 */
function makePanelUser(string $role, ?Employee $employee = null): User
{
    (new RoleSeeder)->run();

    $user = User::factory()->create([
        'employee_id' => $employee?->id,
        'nip' => $employee?->nip,
    ]);
    $user->assignRole($role);

    return $user;
}

/**
 * Struktur organisasi kecil untuk uji pengajuan: divisi SS dengan Danru (atasan), dua anggota, Manager,
 * dan satu Admin HR. Master data, permission, dan alur approval bawaan ikut dibuat.
 *
 * @return object{department: Department, supervisor: User, employee: User, peer: User, manager: User, hr: User}
 */
function makeRequestOrg(): object
{
    (new RoleSeeder)->run();
    (new MasterDataSeeder)->run();
    (new ApprovalFlowSeeder)->run();

    $department = Department::query()->where('code', 'SS')->firstOrFail();
    $position = fn (string $name): int => Position::query()->where('name', $name)->value('id');

    $supervisor = employeeAccount(['department_id' => $department->id, 'position_id' => $position('Danru')], [User::ROLE_SUPERVISOR]);
    $member = ['department_id' => $department->id, 'position_id' => $position('Anggota'), 'supervisor_id' => $supervisor->employee_id];

    return (object) [
        'department' => $department,
        'supervisor' => $supervisor,
        'employee' => employeeAccount([...$member, 'join_date' => now()->subYears(2)]),
        'peer' => employeeAccount($member),
        'manager' => employeeAccount(['department_id' => $department->id, 'position_id' => $position('Manager')]),
        'hr' => makePanelUser(User::ROLE_ADMIN_HR),
    ];
}

/**
 * Pegawai aktif beserta akun login (role pegawai + role tambahan).
 *
 * @param  array<string, mixed>  $attributes
 * @param  list<string>  $roles
 */
function employeeAccount(array $attributes = [], array $roles = []): User
{
    $employee = Employee::factory()->create($attributes);
    $user = User::factory()->create(['employee_id' => $employee->id, 'nip' => $employee->nip, 'email' => null]);
    $user->assignRole([User::ROLE_PEGAWAI, ...$roles]);

    return $user;
}

function leaveTypeId(string $code): int
{
    return LeaveType::query()->where('code', $code)->value('id');
}

/**
 * Organisasi uji penggajian: Anggota bergaji pokok Rp5 jt, satu pegawai punya tunjangan khusus, ada Direktur untuk approval.
 */
function makePayrollOrg(): object
{
    $org = makeRequestOrg();
    (new PayrollDefaultsSeeder)->run();

    $component = fn (string $code): SalaryComponent => SalaryComponent::query()->where('code', $code)->firstOrFail();
    $anggota = Position::query()->where('name', 'Anggota')->firstOrFail();
    $anggota->salaryItems()->create(['salary_component_id' => $component('GAPOK')->id, 'amount' => 5000000]);
    $anggota->salaryItems()->create(['salary_component_id' => $component('UANG_MAKAN')->id, 'amount' => 20000]);
    $org->employee->employee->salaryItems()->create(['salary_component_id' => $component('TUNJ_JABATAN')->id, 'amount' => 500000]);
    $org->employee->employee->payrollProfile()->create(['ptkp_status' => PtkpStatus::K1]);

    $org->payroll = makePanelUser(User::ROLE_ADMIN_PAYROLL);
    $org->director = employeeAccount(['position_id' => Position::query()->where('name', 'Direktur')->value('id')]);

    return $org;
}

function payslipOf(PayrollPeriod $period, User $user): Payslip
{
    return Payslip::query()->where('payroll_period_id', $period->id)->where('employee_id', $user->employee_id)->with('items')->firstOrFail();
}

/**
 * Organisasi uji keuangan: organisasi penggajian + bagan akun bawaan, alur pengeluaran/jurnal, dan akun Keuangan.
 */
function makeFinanceOrg(): object
{
    $org = makePayrollOrg();
    (new LedgerDefaultsSeeder)->run();
    $org->finance = makePanelUser(User::ROLE_FINANCE);

    return $org;
}

function accountId(string $systemKey): int
{
    return Account::system($systemKey)->id;
}
