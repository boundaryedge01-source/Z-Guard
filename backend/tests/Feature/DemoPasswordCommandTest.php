<?php

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\TenantDatabaseSeeder;
use Illuminate\Support\Facades\Hash;

it('replaces the default password of the demo employee accounts only', function () {
    (new TenantDatabaseSeeder)->run();
    (new DemoSeeder)->run();
    $other = User::factory()->create(['nip' => 'Z9999', 'password' => 'password']);
    User::query()->where('nip', 'A0225')->firstOrFail()->createToken('hp');
    $this->useCentralContext();

    $this->artisan('zguard:demo-password', ['tenant' => 'test', '--password' => 'PegawaiContoh123'])
        ->expectsOutputToContain('5 akun diganti')
        ->doesntExpectOutputToContain('PegawaiContoh123')
        ->assertSuccessful();

    $this->tenant->run(function () use ($other): void {
        foreach (User::query()->whereIn('nip', DemoSeeder::ACCOUNT_NIPS)->get() as $user) {
            expect(Hash::check('PegawaiContoh123', $user->password))->toBeTrue()
                ->and($user->tokens()->count())->toBe(0);
        }
        expect(User::query()->whereIn('nip', DemoSeeder::ACCOUNT_NIPS)->count())->toBe(5)
            ->and(Hash::check('password', $other->refresh()->password))->toBeTrue();
    });

    // Deploy berikutnya dengan password yang sama tidak mengubah apa pun (aplikasi tetap login).
    $this->artisan('zguard:demo-password', ['tenant' => 'test', '--password' => 'PegawaiContoh123'])
        ->expectsOutputToContain('0 akun diganti')
        ->assertSuccessful();
});

it('refuses an unknown company or a short password', function () {
    $this->useCentralContext();

    $this->artisan('zguard:demo-password', ['tenant' => 'tidakada', '--password' => 'PegawaiContoh123'])->assertFailed();
    $this->artisan('zguard:demo-password', ['tenant' => 'test', '--password' => 'pendek'])->assertFailed();
});
