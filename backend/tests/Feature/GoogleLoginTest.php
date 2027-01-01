<?php

use App\Domain\Auth\GoogleOAuth;
use App\Filament\Auth\GoogleTwoFactorChallenge;
use App\Http\Controllers\GoogleAuthController;
use App\Models\Owner;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    config([
        'services.google.client_id' => 'client-123.apps.googleusercontent.com',
        'services.google.client_secret' => 'rahasia-klien',
    ]);
});

/**
 * Google menjawab penukaran kode dengan id_token berisi klaim ini.
 *
 * @param  array<string, mixed>  $claims
 */
function fakeGoogleToken(array $claims = []): void
{
    $encode = fn (array $part): string => rtrim(strtr(base64_encode(json_encode($part)), '+/', '-_'), '=');
    $idToken = $encode(['alg' => 'RS256']).'.'.$encode([
        'iss' => 'https://accounts.google.com',
        'aud' => 'client-123.apps.googleusercontent.com',
        'exp' => now()->addHour()->getTimestamp(),
        'sub' => '1098765432',
        'email' => 'budi@gmail.com',
        'email_verified' => true,
        ...$claims,
    ]).'.tanda-tangan';

    Http::fake([GoogleOAuth::TOKEN_URL => Http::response(['id_token' => $idToken, 'access_token' => 'x'])]);
}

function stateFrom(string $location): string
{
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    return $query['state'];
}

/**
 * Ikuti pengalihan ke Google lalu kembali ke callback, seperti browser.
 */
function googleRoundTrip($test, string $startUrl, string $host = ''): TestResponse
{
    $location = $test->get($host.$startUrl)->assertRedirect()->headers->get('Location');
    expect($location)->toStartWith('https://accounts.google.com/');

    return $test->get($host.'/auth/google/callback?'.http_build_query(['state' => stateFrom($location), 'code' => 'kode-google']));
}

function pkcePair(): array
{
    $verifier = str_repeat('v', 43).bin2hex(random_bytes(8));
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

    return [$verifier, $challenge];
}

it('hides Google login while the OAuth client is not configured', function () {
    config(['services.google.client_id' => null]);

    $this->get('/admin/login')->assertOk()->assertDontSee('Lanjutkan dengan Google');
    $this->get('/auth/google/redirect')->assertRedirect(url('/admin/login'));
});

it('shows the Google button on the admin login when configured', function () {
    $this->get('/admin/login')->assertOk()->assertSee('Lanjutkan dengan Google');
});

it('signs an admin in with a verified Google email and remembers the account', function () {
    $admin = makePanelUser(User::ROLE_SUPERADMIN);
    $admin->update(['email' => 'budi@gmail.com']);
    fakeGoogleToken();

    googleRoundTrip($this, '/auth/google/redirect')->assertRedirect(url('/admin'));

    $this->assertAuthenticatedAs($admin);
    expect($admin->refresh()->google_sub)->toBe('1098765432')
        ->and($admin->google_email)->toBe('budi@gmail.com');
    Http::assertSent(fn ($request): bool => $request['client_secret'] === 'rahasia-klien'
        && $request['redirect_uri'] === url('/auth/google/callback'));
});

it('refuses an unverified email, a foreign audience and an unknown account', function (array $claims) {
    makePanelUser(User::ROLE_SUPERADMIN)->update(['email' => 'budi@gmail.com']);
    fakeGoogleToken($claims);

    googleRoundTrip($this, '/auth/google/redirect')->assertRedirect(url('/admin/login'));

    $this->assertGuest();
})->with([
    'email belum diverifikasi' => [['email_verified' => false]],
    'klien lain' => [['aud' => 'klien-lain.apps.googleusercontent.com']],
    'kedaluwarsa' => [['exp' => now()->subHour()->getTimestamp()]],
    'akun lain' => [['email' => 'orang-lain@gmail.com', 'sub' => '555']],
]);

it('accepts each state only once', function () {
    makePanelUser(User::ROLE_SUPERADMIN)->update(['email' => 'budi@gmail.com']);
    fakeGoogleToken();

    $state = stateFrom($this->get('/auth/google/redirect')->headers->get('Location'));
    $this->get('/auth/google/callback?state='.$state.'&code=a')->assertRedirect(url('/admin'));
    auth()->logout();

    $this->get('/auth/google/callback?state='.$state.'&code=a')->assertRedirect(url('/admin/login'));
    $this->assertGuest();
});

it('keeps asking for the 2FA code after Google when the account has 2FA', function () {
    $admin = makePanelUser(User::ROLE_SUPERADMIN);
    $secret = app(Google2FA::class)->generateSecretKey(16);
    $admin->forceFill(['email' => 'budi@gmail.com', 'app_authentication_secret' => $secret])->save();
    fakeGoogleToken();

    googleRoundTrip($this, '/auth/google/redirect')->assertRedirect(url('/admin/google-2fa'));
    $this->assertGuest();

    Filament::setCurrentPanel('admin');
    Livewire::test(GoogleTwoFactorChallenge::class)
        ->set('data.code', '000000')
        ->call('authenticate')
        ->assertHasErrors();
    $this->assertGuest();

    Livewire::test(GoogleTwoFactorChallenge::class)
        ->set('data.code', app(Google2FA::class)->getCurrentOtp($secret))
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect(url('/admin'));
    $this->assertAuthenticatedAs($admin);
    expect(session(GoogleAuthController::PENDING_SESSION_KEY))->toBeNull();
});

it('sends the 2FA page back to login without a pending Google sign-in', function () {
    Filament::setCurrentPanel('admin');

    Livewire::test(GoogleTwoFactorChallenge::class)->assertRedirect(url('/admin/login'));
});

it('links and unlinks a Google account from the admin profile', function () {
    $admin = makePanelUser(User::ROLE_ADMIN_HR);
    fakeGoogleToken(['email' => 'pribadi@gmail.com']);

    $this->actingAs($admin);
    googleRoundTrip($this, '/auth/google/link')->assertRedirect(url('/admin/profile'));
    expect($admin->refresh()->google_sub)->toBe('1098765432');

    $this->get('/admin/profile')->assertOk()->assertSee('pribadi@gmail.com')->assertSee('Lepas akun Google');
});

it('does not link when the browser session changed to another user', function () {
    $admin = makePanelUser(User::ROLE_ADMIN_HR);
    $other = makePanelUser(User::ROLE_ADMIN_HR);
    fakeGoogleToken();

    $location = $this->actingAs($admin)->get('/auth/google/link')->headers->get('Location');
    $this->actingAs($other)->get('/auth/google/callback?state='.stateFrom($location).'&code=a');

    expect($admin->refresh()->google_sub)->toBeNull()->and($other->refresh()->google_sub)->toBeNull();
});

it('signs an owner in on the central domain', function () {
    $this->useCentralContext();
    $owner = Owner::factory()->create(['email' => 'budi@gmail.com']);
    fakeGoogleToken();

    googleRoundTrip($this, '/auth/google/redirect', 'http://localhost')->assertRedirect('http://localhost/owner');

    $this->assertAuthenticatedAs($owner, 'owner');
});

it('hands the mobile app a one-time code bound to its PKCE verifier', function () {
    $user = makeEmployeeUser();
    $user->forceFill(['google_sub' => '1098765432'])->save();
    fakeGoogleToken(['email' => 'satpam@gmail.com']);
    [$verifier, $challenge] = pkcePair();

    $response = googleRoundTrip($this, '/auth/google/app?'.http_build_query([
        'scheme' => 'id.co.zetakarya.altera',
        'code_challenge' => $challenge,
    ]));
    $location = $response->assertRedirect()->headers->get('Location');
    expect($location)->toStartWith('id.co.zetakarya.altera://auth?code=');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    $this->postJson('/api/v1/auth/google/exchange', ['code' => $query['code'], 'code_verifier' => str_repeat('x', 50)])
        ->assertUnprocessable();

    // Kode hangus setelah percobaan pertama, jadi ulangi alurnya untuk verifier yang benar.
    $location = googleRoundTrip($this, '/auth/google/app?'.http_build_query([
        'scheme' => 'id.co.zetakarya.altera',
        'code_challenge' => $challenge,
    ]))->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    $this->postJson('/api/v1/auth/google/exchange', ['code' => $query['code'], 'code_verifier' => $verifier])
        ->assertOk()
        ->assertJsonStructure(['token', 'employee' => ['nip']])
        ->assertJsonPath('mfa_setup_required', false);
    $this->postJson('/api/v1/auth/google/exchange', ['code' => $query['code'], 'code_verifier' => $verifier])
        ->assertUnprocessable();
});

it('tells the app when the Google account is not linked yet', function () {
    makeEmployeeUser();
    fakeGoogleToken();
    [, $challenge] = pkcePair();

    $location = googleRoundTrip($this, '/auth/google/app?'.http_build_query([
        'scheme' => 'id.co.zetakarya.altera',
        'code_challenge' => $challenge,
    ]))->headers->get('Location');

    expect($location)->toBe('id.co.zetakarya.altera://auth?error=not_linked');
});

it('rejects web schemes as the app return address', function () {
    [, $challenge] = pkcePair();

    $this->get('/auth/google/app?'.http_build_query(['scheme' => 'https', 'code_challenge' => $challenge]))
        ->assertSessionHasErrors('scheme');
    $this->get('/auth/google/app?'.http_build_query(['scheme' => 'javascript', 'code_challenge' => $challenge]))
        ->assertSessionHasErrors('scheme');
});

it('links Google from the app profile only with the same login token', function () {
    $user = makeEmployeeUser();
    fakeGoogleToken(['email' => 'satpam@gmail.com']);
    [$verifier, $challenge] = pkcePair();

    $ticket = $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/google/link')->assertOk()->json('ticket');
    $location = googleRoundTrip($this, '/auth/google/app?'.http_build_query([
        'scheme' => 'id.co.zetakarya.altera',
        'code_challenge' => $challenge,
        'link' => $ticket,
    ]))->headers->get('Location');
    expect($location)->toStartWith('id.co.zetakarya.altera://auth?link_code=');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/me/google/link/confirm', ['code' => $query['link_code'], 'code_verifier' => $verifier])
        ->assertOk()
        ->assertJsonPath('google_linked', true)
        ->assertJsonPath('google_email', 'satpam@gmail.com');

    $this->actingAs($user, 'sanctum')->deleteJson('/api/v1/me/google')->assertOk()->assertJsonPath('google_linked', false);
});
