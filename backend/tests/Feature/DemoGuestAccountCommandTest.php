<?php

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\TenantDatabaseSeeder;
use Illuminate\Support\Facades\Hash;

function guestAccountArguments(array $overrides = []): array
{
    return array_merge([
        'tenant' => 'test',
        '--nama' => 'Reza',
        '--nip' => 'REZA01',
        '--email' => 'reza@altera.test',
        '--password' => 'TamuUjiCoba123',
    ], $overrides);
}

it('creates an app account as guard and a web account as HR admin', function () {
    (new TenantDatabaseSeeder)->run();
    (new DemoSeeder)->run();
    $this->useCentralContext();

    $this->artisan('zguard:akun-uji', guestAccountArguments())
        ->expectsOutputToContain('Akun uji Reza: dibuat')
        ->doesntExpectOutputToContain('TamuUjiCoba123')
        ->assertSuccessful();

    $this->tenant->run(function (): void {
        $template = Employee::query()->where('nip', 'A0225')->firstOrFail();
        $employee = Employee::query()->where('nip', 'REZA01')->firstOrFail();
        expect($employee->name)->toBe('Reza')
            ->and($employee->area_id)->toBe($template->area_id)
            ->and($employee->supervisor_id)->toBe($template->supervisor_id)
            ->and($employee->position_id)->toBe($template->position_id);

        $app = User::query()->where('nip', 'REZA01')->firstOrFail();
        expect($app->employee_id)->toBe($employee->id)
            ->and($app->hasRole(User::ROLE_PEGAWAI))->toBeTrue()
            ->and($app->requiresAppMfa())->toBeFalse()
            ->and(Hash::check('TamuUjiCoba123', $app->password))->toBeTrue();

        $web = User::query()->where('email', 'reza@altera.test')->firstOrFail();
        expect($web->hasRole(User::ROLE_ADMIN_HR))->toBeTrue()
            ->and($web->employee_id)->toBeNull()
            ->and($web->is_active)->toBeTrue()
            ->and(Hash::check('TamuUjiCoba123', $web->password))->toBeTrue();
    });

    $this->postJson('http://test.localhost/api/v1/auth/login', [
        'nip' => 'REZA01', 'password' => 'TamuUjiCoba123', 'device_name' => 'hp-reza',
    ])->assertOk()->assertJsonPath('employee.nip', 'REZA01');
});

it('is safe to run on every deploy and follows a new password', function () {
    (new TenantDatabaseSeeder)->run();
    (new DemoSeeder)->run();
    $this->useCentralContext();

    $this->artisan('zguard:akun-uji', guestAccountArguments())->assertSuccessful();
    $this->tenant->run(fn () => User::query()->where('nip', 'REZA01')->firstOrFail()->createToken('hp'));

    $this->artisan('zguard:akun-uji', guestAccountArguments())
        ->expectsOutputToContain('sudah ada, 0 password diganti')
        ->assertSuccessful();
    $this->tenant->run(function (): void {
        expect(User::query()->where('nip', 'REZA01')->firstOrFail()->tokens()->count())->toBe(1);
    });

    $this->artisan('zguard:akun-uji', guestAccountArguments(['--password' => 'PasswordBaruReza9']))
        ->expectsOutputToContain('2 password diganti')
        ->assertSuccessful();

    $this->tenant->run(function (): void {
        expect(Employee::query()->where('nip', 'REZA01')->count())->toBe(1)
            ->and(User::query()->where('email', 'reza@altera.test')->count())->toBe(1);
        $app = User::query()->where('nip', 'REZA01')->firstOrFail();
        expect(Hash::check('PasswordBaruReza9', $app->password))->toBeTrue()
            ->and($app->tokens()->count())->toBe(0);
    });
});

it('keeps an account that the admin deactivated inactive', function () {
    (new TenantDatabaseSeeder)->run();
    (new DemoSeeder)->run();
    $this->useCentralContext();
    $this->artisan('zguard:akun-uji', guestAccountArguments())->assertSuccessful();
    $this->tenant->run(fn () => User::query()->where('email', 'reza@altera.test')->update(['is_active' => false]));

    $this->artisan('zguard:akun-uji', guestAccountArguments())->assertSuccessful();

    $this->tenant->run(function (): void {
        expect(User::query()->where('email', 'reza@altera.test')->firstOrFail()->is_active)->toBeFalse();
    });
});

it('refuses a short password, an unknown company, or a company without demo data', function () {
    (new TenantDatabaseSeeder)->run();
    $this->useCentralContext();

    $this->artisan('zguard:akun-uji', guestAccountArguments(['--password' => 'pendek']))->assertFailed();
    $this->artisan('zguard:akun-uji', guestAccountArguments(['tenant' => 'tidakada']))->assertFailed();
    $this->artisan('zguard:akun-uji', guestAccountArguments())
        ->expectsOutputToContain('perusahaan peragaan')
        ->assertFailed();
});
