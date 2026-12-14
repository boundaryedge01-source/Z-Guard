<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('resets the password of a company admin from the server console', function () {
    $user = User::factory()->create(['email' => 'hr@zeta.test', 'is_active' => false]);
    $this->useCentralContext();

    $this->artisan('zguard:reset-password', ['tenant' => 'test', 'email' => 'hr@zeta.test', '--password' => 'PasswordBaru123'])
        ->expectsOutputToContain('PasswordBaru123')
        ->assertSuccessful();

    $this->tenant->run(function () use ($user): void {
        $user->refresh();

        expect(Hash::check('PasswordBaru123', $user->password))->toBeTrue()
            ->and($user->is_active)->toBeTrue();
    });
});

it('refuses an unknown company or email', function () {
    $this->useCentralContext();

    $this->artisan('zguard:reset-password', ['tenant' => 'tidakada', 'email' => 'hr@zeta.test'])->assertFailed();
    $this->artisan('zguard:reset-password', ['tenant' => 'test', 'email' => 'tidakada@zeta.test'])->assertFailed();
    $this->artisan('zguard:reset-password', ['tenant' => 'test', 'email' => 'x@zeta.test', '--password' => 'pendek'])->assertFailed();
});
