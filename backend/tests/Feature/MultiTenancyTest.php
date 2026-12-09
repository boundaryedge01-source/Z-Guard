<?php

use App\Domain\Employees\EmployeeAccountService;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Http\Middleware\EnsureTenantIsAccessible;
use App\Imports\EmployeesImport;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

it('keeps each company data in its own database', function () {
    makeEmployeeUser();
    $other = $this->createTenantFromTemplate('other');

    $this->postJson('http://other.localhost/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'rahasia123'])
        ->assertUnprocessable();

    expect($other->run(fn (): int => Employee::query()->count()))->toBe(0)
        ->and($this->tenant->run(fn (): int => Employee::query()->count()))->toBe(1);
});

it('does not accept a token from another company', function () {
    makeEmployeeUser();
    $token = $this->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'rahasia123'])->json('token');
    $this->createTenantFromTemplate('other');

    $this->withToken($token)->getJson('http://other.localhost/api/v1/me')->assertUnauthorized();
    $this->withToken($token)->getJson('/api/v1/me')->assertOk();
});

it('blocks the tenant API and admin panel on the central domain', function () {
    $this->getJson('http://localhost/api/v1/branding')->assertNotFound();
    $this->get('http://localhost/admin/login')->assertNotFound();
});

it('returns 404 for an unknown company domain', function () {
    $this->getJson('http://unknown.localhost/api/v1/branding')->assertNotFound();
});

it('serves the company branding to the app', function () {
    $this->tenant->update(['brand_name' => 'Garda Prima', 'primary_color' => '#0F766E']);

    $this->getJson('/api/v1/branding')
        ->assertOk()
        ->assertJsonPath('data.company_name', 'PT Uji Coba')
        ->assertJsonPath('data.brand_name', 'Garda Prima')
        ->assertJsonPath('data.primary_color', '#0F766E')
        ->assertJsonPath('data.logo_url', null);
});

it('shows the company brand name in the admin panel', function () {
    $this->tenant->update(['brand_name' => 'Garda Prima']);

    $this->get('/admin/login')->assertOk()->assertSee('Garda Prima');
});

it('locks out a deactivated company', function () {
    makeEmployeeUser();
    $this->tenant->update(['is_active' => false]);

    $this->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'rahasia123'])
        ->assertForbidden()
        ->assertJsonPath('message', EnsureTenantIsAccessible::MESSAGE);
    $this->get('/admin/login')->assertForbidden();
});

it('locks out a company whose subscription has ended', function () {
    $this->tenant->update(['subscription_ends_at' => today()->subDay()]);

    $this->getJson('/api/v1/branding')->assertForbidden();

    $this->tenant->update(['subscription_ends_at' => today()]);

    $this->getJson('/api/v1/branding')->assertOk();
});

it('stores files in a separate folder per company', function () {
    expect(storage_path())->toEndWith('tenant_test')
        ->and(config('filesystems.disks.local.root'))->toEndWith('tenant_test/app/private/');
});

it('stops adding employees when the plan quota is full', function () {
    $this->tenant->update(['max_employees' => 1]);
    Employee::factory()->create();
    $this->actingAs(makePanelUser(User::ROLE_ADMIN_HR));

    Livewire::test(CreateEmployee::class)
        ->fillForm([
            'nip' => 'B1234',
            'name' => 'Rina Marlina',
            'department_id' => Department::factory()->create()->id,
            'position_id' => Position::factory()->create()->id,
            'employment_status' => 'tetap',
            'initial_password' => 'rahasia123',
        ])
        ->call('create')
        ->assertNotified('Kuota pegawai penuh');

    expect(Employee::query()->where('nip', 'B1234')->exists())->toBeFalse();
});

it('reports import rows beyond the plan quota', function () {
    $this->tenant->update(['max_employees' => 1]);
    (new RoleSeeder)->run();

    $import = new EmployeesImport(app(EmployeeAccountService::class));
    $import->collection(collect([
        collect(['nip' => 'C0001', 'nama' => 'Pegawai Satu']),
        collect(['nip' => 'C0002', 'nama' => 'Pegawai Dua']),
    ]));

    expect(Employee::query()->pluck('nip')->all())->toBe(['C0001'])
        ->and($import->errors)->toHaveCount(1)
        ->and($import->errors[0])->toContain('Baris 3')->toContain('Kuota pegawai');
});

it('allows HTTPS certificates only for known domains', function (string $domain, int $status) {
    $this->createTenantFromTemplate('acme')->domains()->create(['domain' => 'hr.acme.co.id']);

    $this->get('http://localhost/_tls/allowed?domain='.$domain)->assertStatus($status);
})->with([
    'domain pusat' => ['localhost', 200],
    'subdomain tenant' => ['acme.localhost', 200],
    'domain sendiri tenant' => ['hr.acme.co.id', 200],
    'subdomain tak dikenal' => ['nope.localhost', 404],
    'domain asing' => ['evil.example.com', 404],
]);
