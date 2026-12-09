<?php

use App\Models\Area;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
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
