<?php

use App\Models\Owner;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

it('hashes new passwords with Argon2id', function () {
    expect(Hash::make('rahasia123'))->toStartWith('$argon2id$');

    $user = makeEmployeeUser();
    expect($user->fresh()->password)->toStartWith('$argon2id$');
});

it('accepts a legacy bcrypt password once and upgrades it to Argon2id', function () {
    $user = makeEmployeeUser();
    DB::table('users')->where('id', $user->id)->update(['password' => password_hash('rahasia123', PASSWORD_BCRYPT)]);

    $this->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'rahasia123'])->assertOk();

    $stored = DB::table('users')->where('id', $user->id)->value('password');
    expect($stored)->toStartWith('$argon2id$')
        ->and(Hash::check('rahasia123', $stored))->toBeTrue();
});

it('forces panel users without 2FA to set it up first', function () {
    config(['zguard.security.require_mfa' => true]);
    $admin = makePanelUser(User::ROLE_SUPERADMIN);

    $this->actingAs($admin)->get('/admin')
        ->assertRedirect(Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl());

    $admin->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $this->actingAs($admin->fresh())->get('/admin')->assertOk();
});

it('forces the owner panel to use 2FA as well', function () {
    config(['zguard.security.require_mfa' => true]);
    $this->useCentralContext();
    $owner = Owner::factory()->create();

    $this->actingAs($owner, 'owner')->get('http://localhost/owner')
        ->assertRedirect(Filament::getPanel('owner')->getSetUpRequiredMultiFactorAuthenticationUrl());

    $owner->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $this->actingAs($owner->fresh(), 'owner')->get('http://localhost/owner')->assertOk();
});

it('stores the 2FA secret and recovery codes encrypted', function () {
    $admin = makePanelUser(User::ROLE_SUPERADMIN);
    $admin->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $admin->saveAppAuthenticationRecoveryCodes(['kode-satu', 'kode-dua']);

    $raw = DB::table('users')->where('id', $admin->id)->first();
    expect($raw->app_authentication_secret)->not->toContain('JBSWY3DPEHPK3PXP')
        ->and($raw->app_authentication_recovery_codes)->not->toContain('kode-satu')
        ->and($admin->fresh()->getAppAuthenticationRecoveryCodes())->toBe(['kode-satu', 'kode-dua'])
        ->and($admin->toArray())->not->toHaveKey('app_authentication_secret');
});

it('resets 2FA from the server console for a company admin and an owner', function () {
    $admin = makePanelUser(User::ROLE_SUPERADMIN);
    $admin->forceFill(['email' => 'hr@zeta.test'])->save();
    $admin->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    $this->useCentralContext();
    $owner = Owner::factory()->create(['email' => 'pemilik@zguard.test']);
    $owner->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    $this->artisan('zguard:mfa-reset', ['tenant' => 'test', 'email' => 'hr@zeta.test'])->assertSuccessful();
    $this->artisan('zguard:mfa-reset', ['tenant' => 'owner', 'email' => 'pemilik@zguard.test'])->assertSuccessful();
    $this->artisan('zguard:mfa-reset', ['tenant' => 'test', 'email' => 'tidakada@zeta.test'])->assertFailed();

    expect($owner->fresh()->hasTwoFactorEnabled())->toBeFalse();
    $this->tenant->run(fn () => expect($admin->fresh()->hasTwoFactorEnabled())->toBeFalse());
});

it('locks out the sixth wrong login in a minute', function () {
    makeEmployeeUser();

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'salah'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'rahasia123'])->assertTooManyRequests();
});

it('locks a NIP for an hour after 20 failures from different addresses', function () {
    makeEmployeeUser();

    foreach (range(1, 20) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
            ->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'salah'])
            ->assertUnprocessable();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
        ->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'rahasia123'])
        ->assertTooManyRequests()
        ->assertJsonPath('message', 'Terlalu banyak percobaan login. Coba lagi dalam 1 jam.');
});
