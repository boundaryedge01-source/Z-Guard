<?php

namespace App\Models;

use App\Models\Concerns\HasGoogleAccount;
use App\Models\Concerns\HasTwoFactorAuthentication;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['employee_id', 'name', 'email', 'nip', 'password', 'is_active', 'fcm_token', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasGoogleAccount, HasRoles, HasTwoFactorAuthentication, Notifiable;

    public const ROLE_SUPERADMIN = 'superadmin';

    public const ROLE_ADMIN_HR = 'admin_hr';

    public const ROLE_ADMIN_PAYROLL = 'admin_payroll';

    public const ROLE_SUPERVISOR = 'supervisor';

    /** Keuangan: pembukuan, realisasi pengeluaran, dan aset. */
    public const ROLE_FINANCE = 'finance';

    public const ROLE_PEGAWAI = 'pegawai';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Role yang boleh masuk ke panel web admin.
     *
     * @var list<string>
     */
    public const PANEL_ROLES = [
        self::ROLE_SUPERADMIN,
        self::ROLE_ADMIN_HR,
        self::ROLE_ADMIN_PAYROLL,
        self::ROLE_FINANCE,
        self::ROLE_SUPERVISOR,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'fcm_token' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin' && $this->is_active && $this->hasAnyRole(self::PANEL_ROLES);
    }

    /**
     * Aplikasi HP: 2FA wajib untuk atasan (punya anak buah) dan akun berperan panel; satpam boleh memilih.
     * Mengikuti saklar yang sama dengan panel web (REQUIRE_MFA).
     */
    public function requiresAppMfa(): bool
    {
        if (! config('zguard.security.require_mfa')) {
            return false;
        }

        return $this->hasAnyRole(self::PANEL_ROLES) || ($this->employee?->subordinates()->exists() ?? false);
    }

    /**
     * Supervisor yang bukan admin hanya melihat data timnya.
     */
    public function isScopedToTeam(): bool
    {
        return $this->hasRole(self::ROLE_SUPERVISOR)
            && ! $this->hasAnyRole([self::ROLE_SUPERADMIN, self::ROLE_ADMIN_HR, self::ROLE_ADMIN_PAYROLL, self::ROLE_FINANCE]);
    }
}
