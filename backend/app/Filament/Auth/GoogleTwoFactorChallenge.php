<?php

namespace App\Filament\Auth;

use App\Domain\Audit\AuditLogger;
use App\Domain\Auth\TwoFactorCodes;
use App\Http\Controllers\GoogleAuthController;
use App\Models\Owner;
use App\Models\User;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use DanHarrin\LivewireRateLimiting\WithRateLimiting;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Kode 2FA setelah "Lanjutkan dengan Google" (halaman login bawaan Filament hanya untuk alur password).
 *
 * @property-read Schema $form
 */
class GoogleTwoFactorChallenge extends SimplePage
{
    use WithRateLimiting;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(): void
    {
        if ($this->pendingAccount() === null) {
            $this->redirect(Filament::getLoginUrl());

            return;
        }

        $this->form->fill();
    }

    public function getTitle(): string|Htmlable
    {
        return 'Kode 2FA';
    }

    public function getHeading(): string|Htmlable
    {
        return 'Masukkan kode 2FA';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Akun Google sudah dikenali. Buka Google Authenticator lalu ketik kode 6 angka untuk akun ini.';
    }

    public function form(Schema $schema): Schema
    {
        $account = $this->pendingAccount();

        return $schema
            ->components($account === null ? [] : app(TwoFactorCodes::class)->provider()->getChallengeFormComponents($account))
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('authenticate')
                ->footer([
                    Actions::make([
                        Action::make('authenticate')->label('Masuk')->submit('authenticate'),
                    ])->fullWidth(),
                ]),
            Actions::make([
                Action::make('backToLogin')
                    ->label('Kembali ke halaman masuk')
                    ->link()
                    ->url(fn (): ?string => Filament::getLoginUrl()),
            ])->alignCenter(),
        ]);
    }

    public function authenticate(): void
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            Notification::make()->danger()
                ->title('Terlalu banyak percobaan.')
                ->body("Coba lagi dalam {$exception->secondsUntilAvailable} detik.")
                ->send();

            return;
        }

        $account = $this->pendingAccount();
        if ($account === null) {
            Notification::make()->danger()->title('Waktu memasukkan kode sudah habis. Ulangi login.')->send();
            $this->redirect(Filament::getLoginUrl());

            return;
        }

        // Aturan validasi komponen memeriksa kode 6 angka atau kode pemulihan.
        $this->form->getState();

        session()->forget(GoogleAuthController::PENDING_SESSION_KEY);
        Filament::auth()->login($account);
        session()->regenerate();
        app(AuditLogger::class)->record('auth.google_login', $account, ['panel' => Filament::getId(), 'mfa' => true], actor: $account);

        $this->redirectIntended(Filament::getUrl());
    }

    private function pendingAccount(): User|Owner|null
    {
        $pending = session(GoogleAuthController::PENDING_SESSION_KEY);
        if (! is_array($pending) || ($pending['panel'] ?? null) !== Filament::getId()
            || ($pending['expires_at'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $account = Filament::auth()->getProvider()->retrieveById($pending['id']); // @phpstan-ignore method.notFound
        if (! ($account instanceof User || $account instanceof Owner)
            || ! $account->is_active
            || ! $account->canAccessPanel(Filament::getCurrentOrDefaultPanel())
            || ! $account->hasTwoFactorEnabled()) {
            return null;
        }

        return $account;
    }
}
