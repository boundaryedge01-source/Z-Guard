<?php

use App\Models\User;
use Database\Seeders\RoleSeeder;

it('logs in with NIP and password and returns a token', function () {
    makeEmployeeUser();

    $response = $this->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'rahasia123']);

    $response->assertOk()
        ->assertJsonStructure(['token', 'employee' => ['nip', 'name', 'call_name', 'area']])
        ->assertJsonPath('employee.nip', 'A0225');
});

it('rejects a wrong password', function () {
    makeEmployeeUser();

    $this->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'salah'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('nip');
});

it('rejects an inactive employee', function () {
    $user = makeEmployeeUser();
    $user->employee->update(['is_active' => false]);

    $this->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'rahasia123'])
        ->assertUnprocessable();
});

it('blocks admin accounts without an employee from the mobile API', function () {
    (new RoleSeeder)->run();
    $admin = User::factory()->create();

    $this->actingAs($admin, 'sanctum')->getJson('/api/v1/home')->assertForbidden();
});

it('changes the password with the current password', function () {
    $user = makeEmployeeUser();

    $this->actingAs($user, 'sanctum')->putJson('/api/v1/me/password', [
        'current_password' => 'rahasia123',
        'password' => 'passwordbaru1',
        'password_confirmation' => 'passwordbaru1',
    ])->assertOk();

    $this->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'passwordbaru1'])->assertOk();
});

it('refuses a password change with a wrong current password', function () {
    $user = makeEmployeeUser();

    $this->actingAs($user, 'sanctum')->putJson('/api/v1/me/password', [
        'current_password' => 'keliru',
        'password' => 'passwordbaru1',
        'password_confirmation' => 'passwordbaru1',
    ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
});
