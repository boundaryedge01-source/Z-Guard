<?php

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

function enableTwoFactor(User $user): string
{
    $secret = app(Google2FA::class)->generateSecretKey(16);
    $user->forceFill(['app_authentication_secret' => $secret])->save();

    return $secret;
}

it('asks for the 2FA code after the password when the account has 2FA', function () {
    $user = makeEmployeeUser();
    $secret = enableTwoFactor($user);

    $challenge = $this->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'rahasia123'])
        ->assertOk()
        ->assertJsonPath('mfa_required', true)
        ->assertJsonMissingPath('token')
        ->json('challenge');

    $this->postJson('/api/v1/auth/2fa', ['challenge' => $challenge, 'code' => '000000'])
        ->assertUnprocessable()->assertJsonValidationErrors('code');

    $this->postJson('/api/v1/auth/2fa', ['challenge' => $challenge, 'code' => app(Google2FA::class)->getCurrentOtp($secret)])
        ->assertOk()
        ->assertJsonStructure(['token', 'employee']);

    // Tantangan hanya sekali pakai.
    $this->postJson('/api/v1/auth/2fa', ['challenge' => $challenge, 'code' => '123456'])
        ->assertUnprocessable()->assertJsonValidationErrors('challenge');
});

it('ends the challenge after five wrong codes', function () {
    $user = makeEmployeeUser();
    enableTwoFactor($user);
    $challenge = $this->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'rahasia123'])->json('challenge');

    foreach (range(1, 4) as $attempt) {
        $this->postJson('/api/v1/auth/2fa', ['challenge' => $challenge, 'code' => '000000'])->assertJsonValidationErrors('code');
    }
    $this->postJson('/api/v1/auth/2fa', ['challenge' => $challenge, 'code' => '000000'])->assertJsonValidationErrors('challenge');
});

it('accepts a recovery code once', function () {
    $user = makeEmployeeUser();
    enableTwoFactor($user);
    $user->saveAppAuthenticationRecoveryCodes([bcrypt('kode-pemulihan-1')]);

    $login = fn (): string => $this->postJson('/api/v1/auth/login', ['nip' => 'A0225', 'password' => 'rahasia123'])->json('challenge');

    $this->postJson('/api/v1/auth/2fa', ['challenge' => $login(), 'code' => 'kode-pemulihan-1'])->assertOk();
    $this->postJson('/api/v1/auth/2fa', ['challenge' => $login(), 'code' => 'kode-pemulihan-1'])->assertUnprocessable();
});

it('makes supervisors set up 2FA before using the app', function () {
    config(['zguard.security.require_mfa' => true]);
    $org = makeRequestOrg();
    $supervisor = $org->supervisor;
    $supervisor->update(['password' => 'rahasia123']);

    $token = $this->postJson('/api/v1/auth/login', ['nip' => $supervisor->nip, 'password' => 'rahasia123'])
        ->assertOk()
        ->assertJsonPath('mfa_setup_required', true)
        ->json('token');
    $auth = ['Authorization' => 'Bearer '.$token];

    $this->getJson('/api/v1/home', $auth)->assertForbidden()->assertJsonPath('reason', 'mfa_setup_required');
    $this->getJson('/api/v1/me/security', $auth)->assertOk()
        ->assertJsonPath('mfa_required', true)
        ->assertJsonPath('mfa_enabled', false);

    $setup = $this->postJson('/api/v1/me/2fa/setup', [], $auth)->assertOk()->json();
    expect($setup['otpauth_url'])->toStartWith('otpauth://totp/')
        ->and($setup['qr'][0])->toMatch('/^[01]+$/')
        ->and(strlen($setup['qr'][0]))->toBe(count($setup['qr']));

    $this->postJson('/api/v1/me/2fa/confirm', ['code' => '000000'], $auth)->assertUnprocessable();
    $codes = $this->postJson('/api/v1/me/2fa/confirm', ['code' => app(Google2FA::class)->getCurrentOtp($setup['secret'])], $auth)
        ->assertOk()
        ->assertJsonPath('mfa_enabled', true)
        ->json('recovery_codes');
    expect($codes)->toHaveCount(8);

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/home', $auth)->assertOk();

    // Atasan tidak bisa mematikan 2FA.
    $this->postJson('/api/v1/me/2fa/disable', ['code' => $codes[0]], $auth)->assertForbidden();
});

it('keeps 2FA optional for guards without a team', function () {
    config(['zguard.security.require_mfa' => true]);
    $user = makeEmployeeUser();

    $this->actingAs($user, 'sanctum')->getJson('/api/v1/home')->assertOk();
    $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/security')->assertOk()->assertJsonPath('mfa_required', false);

    $secret = enableTwoFactor($user);
    $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/2fa/disable', ['code' => '000000'])->assertUnprocessable();
    $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/me/2fa/disable', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
        ->assertOk()
        ->assertJsonPath('mfa_enabled', false);
});

it('lets an admin unlink Google and reset 2FA from the users table', function () {
    $admin = makePanelUser(User::ROLE_SUPERADMIN);
    $user = makeEmployeeUser();
    $user->forceFill(['google_sub' => '42', 'google_email' => 'satpam@gmail.com'])->save();
    enableTwoFactor($user);
    $user->createToken('hp');

    $this->actingAs($admin);
    Filament\Facades\Filament::setCurrentPanel('admin');
    Livewire\Livewire::test(ListUsers::class)
        ->filterTable('account_type', 'mobile')
        ->callTableAction('unlinkGoogle', $user)
        ->callTableAction('resetTwoFactor', $user);

    $user->refresh();
    expect($user->google_sub)->toBeNull()
        ->and($user->hasTwoFactorEnabled())->toBeFalse()
        ->and($user->tokens()->count())->toBe(0);
});
