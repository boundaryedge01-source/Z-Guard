<?php

use App\Domain\Employees\EmployeeAccountService;
use App\Exports\EmployeesTemplateExport;
use App\Filament\Resources\Attendances\AttendanceResource;
use App\Filament\Resources\Attendances\Pages\ListAttendances;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Imports\EmployeesImport;
use App\Models\Area;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\SuperadminSeeder;
use Database\Seeders\TenantDatabaseSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

dataset('admin pages', [
    'dashboard' => '/admin',
    'cabang' => '/admin/branches',
    'departemen' => '/admin/departments',
    'jabatan' => '/admin/positions',
    'klien' => '/admin/clients',
    'area' => '/admin/areas',
    'shift' => '/admin/shifts',
    'libur' => '/admin/holidays',
    'jenis izin' => '/admin/leave-types',
    'pegawai' => '/admin/employees',
    'tambah pegawai' => '/admin/employees/create',
    'absensi' => '/admin/attendances',
    'admin' => '/admin/users',
    'inbox approval' => '/admin/approvals',
    'izin & cuti' => '/admin/leave-requests',
    'buat izin' => '/admin/leave-requests/create',
    'lembur' => '/admin/overtime-requests',
    'buat lembur' => '/admin/overtime-requests/create',
    'resign' => '/admin/resignations',
    'buat resign' => '/admin/resignations/create',
    'koreksi absensi' => '/admin/attendance-corrections',
    'buat koreksi' => '/admin/attendance-corrections/create',
    'alur approval' => '/admin/approval-flows',
    'buat alur approval' => '/admin/approval-flows/create',
    'saldo cuti' => '/admin/leave-balances',
    'profil (ganti password)' => '/admin/profile',
    'log audit' => '/admin/audit-logs',
    'kasbon' => '/admin/loans',
    'buat kasbon' => '/admin/loans/create',
    'periode gaji' => '/admin/payroll-periods',
    'komponen gaji' => '/admin/salary-components',
    'gaji per jabatan' => '/admin/position-salaries',
    'gaji pegawai' => '/admin/employee-salaries',
    'tarif bpjs & pajak' => '/admin/payroll-rates',
    'tabel ter' => '/admin/ter-rates',
    'bagan akun' => '/admin/accounts',
    'jurnal' => '/admin/journals',
    'buat jurnal manual' => '/admin/journals/create',
    'periode buku' => '/admin/fiscal-periods',
    'saldo awal' => '/admin/opening-balances',
    'pusat biaya' => '/admin/cost-centers',
    'laporan keuangan' => '/admin/financial-reports',
    'pembayaran gaji & kasbon' => '/admin/payroll-payments',
    'pengajuan pengeluaran' => '/admin/expenditures',
    'buat pengeluaran' => '/admin/expenditures/create',
    'daftar aset' => '/admin/assets',
    'catat aset' => '/admin/assets/create',
    'penyusutan' => '/admin/depreciation',
    'kategori aset' => '/admin/asset-categories',
    'kategori pengeluaran' => '/admin/expenditure-categories',
    'anggaran' => '/admin/budgets',
    'riwayat patroli' => '/admin/patrol-rounds',
    'titik patroli' => '/admin/patrol-checkpoints',
    'laporan pos' => '/admin/post-reports',
    'permintaan barang' => '/admin/supply-requests',
    'buat permintaan barang' => '/admin/supply-requests/create',
]);

it('lets superadmin open every admin page', function (string $url) {
    $this->seed([TenantDatabaseSeeder::class, SuperadminSeeder::class, DemoSeeder::class]);

    $this->actingAs(User::where('email', 'admin@zguard.local')->firstOrFail())
        ->get($url)
        ->assertOk();
})->with('admin pages');

it('redirects guests to the admin login', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('blocks pegawai accounts from the admin panel', function () {
    $user = makeEmployeeUser();

    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('limits admin hr to hr modules', function () {
    $user = makePanelUser(User::ROLE_ADMIN_HR);

    $this->actingAs($user)->get('/admin/employees')->assertOk();
    $this->actingAs($user)->get('/admin/areas')->assertOk();
    $this->actingAs($user)->get('/admin/attendances')->assertOk();
    $this->actingAs($user)->get('/admin/users')->assertForbidden();
});

it('gives admin payroll read only access to employees', function () {
    $user = makePanelUser(User::ROLE_ADMIN_PAYROLL);
    $employee = Employee::factory()->create();

    $this->actingAs($user)->get('/admin/employees')->assertOk();
    $this->actingAs($user)->get('/admin/employees/create')->assertForbidden();
    $this->actingAs($user)->get("/admin/employees/{$employee->id}/edit")->assertForbidden();
    $this->actingAs($user)->get('/admin/areas')->assertForbidden();
});

it('shows supervisors only their own team', function () {
    $supervisor = Employee::factory()->create();
    $teamMember = Employee::factory()->create(['supervisor_id' => $supervisor->id]);
    $otherEmployee = Employee::factory()->create();
    $teamAttendance = Attendance::factory()->create(['employee_id' => $teamMember->id]);
    $otherAttendance = Attendance::factory()->create(['employee_id' => $otherEmployee->id]);

    $this->actingAs(makePanelUser(User::ROLE_SUPERVISOR, $supervisor));

    Livewire::test(ListEmployees::class)
        ->assertCanSeeTableRecords([$teamMember])
        ->assertCanNotSeeTableRecords([$otherEmployee]);

    Livewire::test(ListAttendances::class)
        ->assertCanSeeTableRecords([$teamAttendance])
        ->assertCanNotSeeTableRecords([$otherAttendance]);

    $this->get(AttendanceResource::getUrl('view', ['record' => $otherAttendance]))->assertNotFound();
});

it('creates a mobile account when an employee is added', function () {
    $this->actingAs(makePanelUser(User::ROLE_ADMIN_HR));
    $department = Department::factory()->create();
    $position = Position::factory()->create();
    $area = Area::factory()->create();

    Livewire::test(CreateEmployee::class)
        ->fillForm([
            'nip' => 'B1234',
            'name' => 'Rina Marlina',
            'department_id' => $department->id,
            'position_id' => $position->id,
            'area_id' => $area->id,
            'employment_status' => 'tetap',
            'initial_password' => 'rahasia123',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $employee = Employee::where('nip', 'B1234')->firstOrFail();
    $user = $employee->user;

    expect($user)->not->toBeNull()
        ->and($user->nip)->toBe('B1234')
        ->and($user->hasRole(User::ROLE_PEGAWAI))->toBeTrue()
        ->and(Hash::check('rahasia123', $user->password))->toBeTrue();

    $this->postJson('/api/v1/auth/login', ['nip' => 'B1234', 'password' => 'rahasia123', 'device_name' => 'test'])
        ->assertOk();
});

it('deactivates the mobile account when the employee is deactivated', function () {
    $this->actingAs(makePanelUser(User::ROLE_ADMIN_HR));
    $mobileUser = makeEmployeeUser();
    $mobileUser->createToken('hp');
    $employee = $mobileUser->employee;

    Livewire::test(EditEmployee::class, ['record' => $employee->getRouteKey()])
        ->fillForm(['is_active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($mobileUser->fresh()->is_active)->toBeFalse()
        ->and($mobileUser->tokens()->count())->toBe(0);
});

it('resets an employee password and revokes app sessions', function () {
    $this->actingAs(makePanelUser(User::ROLE_ADMIN_HR));
    $mobileUser = makeEmployeeUser();
    $mobileUser->createToken('hp');

    Livewire::test(ListEmployees::class)
        ->callAction(TestAction::make('resetPassword')->table($mobileUser->employee), data: ['password' => 'passwordbaru1'])
        ->assertNotified();

    expect(Hash::check('passwordbaru1', $mobileUser->fresh()->password))->toBeTrue()
        ->and($mobileUser->tokens()->count())->toBe(0);
});

it('imports employees from the excel template', function () {
    Storage::fake('local');
    $this->seed([TenantDatabaseSeeder::class, SuperadminSeeder::class, DemoSeeder::class]);
    $this->actingAs(User::where('email', 'admin@zguard.local')->firstOrFail());

    $content = Excel::raw(new EmployeesTemplateExport, Maatwebsite\Excel\Excel::XLSX);
    $file = UploadedFile::fake()->createWithContent('pegawai.xlsx', $content);

    Livewire::test(ListEmployees::class)
        ->callAction('import', data: ['file' => $file])
        ->assertNotified('Import selesai');

    $employee = Employee::where('nip', 'A0999')->firstOrFail();

    expect($employee->name)->toBe('Contoh Nama Pegawai')
        ->and($employee->department->code)->toBe('OPS')
        ->and($employee->supervisor->nip)->toBe('A0100')
        ->and($employee->contract_end->toDateString())->toBe('2026-12-31')
        ->and(Hash::check('A0999', $employee->user->password))->toBeTrue();
});

it('reports rows that reference unknown master data', function () {
    Storage::fake('local');
    $this->seed([TenantDatabaseSeeder::class, SuperadminSeeder::class, DemoSeeder::class]);

    $import = new EmployeesImport(app(EmployeeAccountService::class));
    $import->collection(collect([
        collect(['nip' => 'X0001', 'nama' => 'Tanpa Jabatan', 'jabatan' => 'Astronot']),
        collect(['nip' => '', 'nama' => 'Tanpa NIP']),
    ]));

    expect($import->created)->toBe(0)
        ->and($import->errors)->toHaveCount(2)
        ->and($import->errors[0])->toContain('Jabatan "Astronot" tidak ditemukan')
        ->and($import->errors[1])->toContain('Baris 3');
});

it('shows the attendance detail with selfie to hr', function () {
    Storage::fake('local');
    Storage::disk('local')->put('attendance/2026/12/in-test.jpg', UploadedFile::fake()->image('a.jpg')->getContent());
    $attendance = Attendance::factory()->create([
        'check_in_photo' => 'attendance/2026/12/in-test.jpg',
        'check_in_lat' => -6.2915,
        'check_in_lng' => 106.8075,
        'check_in_distance_m' => 12,
    ]);

    $this->actingAs(makePanelUser(User::ROLE_ADMIN_HR))
        ->get(AttendanceResource::getUrl('view', ['record' => $attendance]))
        ->assertOk()
        ->assertSee($attendance->employee->name)
        ->assertSee('google.com/maps?q=-6.2915,106.8075', escape: false);
});
