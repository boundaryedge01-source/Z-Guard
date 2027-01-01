<?php

namespace App\Filament\Auth;

use App\Domain\Auth\GoogleOAuth;
use App\Models\Owner;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;

/**
 * Profil bawaan Filament ditambah bagian "Akun Google" (hubungkan / lepas).
 */
class EditProfile extends BaseEditProfile
{
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getFormContentComponent(),
            ...Arr::wrap($this->getMultiFactorAuthenticationContentComponent()),
            $this->getGoogleAccountComponent(),
        ]);
    }

    protected function getGoogleAccountComponent(): Component
    {
        return Section::make('Akun Google')
            ->compact()
            ->secondary()
            ->schema([
                Text::make(function (): string {
                    $account = $this->account();

                    return $account?->hasGoogleLinked()
                        ? 'Tersambung ke '.($account->google_email ?? 'akun Google').'. Anda bisa masuk dengan tombol Lanjutkan dengan Google; kode 2FA tetap diminta.'
                        : 'Belum tersambung. Setelah disambungkan, Anda bisa masuk dengan tombol Lanjutkan dengan Google tanpa mengetik password.';
                }),
                Actions::make([
                    Action::make('linkGoogle')
                        ->label('Hubungkan akun Google')
                        ->url(url('/auth/google/link'))
                        ->visible(fn (): bool => GoogleOAuth::isConfigured() && ! $this->account()?->hasGoogleLinked()),
                    Action::make('unlinkGoogle')
                        ->label('Lepas akun Google')
                        ->color('danger')
                        ->outlined()
                        ->requiresConfirmation()
                        ->modalHeading('Lepas akun Google?')
                        ->modalDescription('Setelah dilepas, masuk hanya dengan email dan password sampai Anda menyambungkannya lagi.')
                        ->modalSubmitActionLabel('Lepas')
                        ->action(function (): void {
                            $this->account()?->unlinkGoogle();
                            Notification::make()->success()->title('Akun Google dilepas.')->send();
                        })
                        ->visible(fn (): bool => (bool) $this->account()?->hasGoogleLinked()),
                ]),
            ])
            ->visible(fn (): bool => GoogleOAuth::isConfigured() || (bool) $this->account()?->hasGoogleLinked());
    }

    private function account(): User|Owner|null
    {
        $account = Filament::auth()->user();

        return $account instanceof User || $account instanceof Owner ? $account : null;
    }
}
