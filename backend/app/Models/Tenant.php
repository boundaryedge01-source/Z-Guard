<?php

namespace App\Models;

use App\Enums\Module;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * Perusahaan penyewa (white label). Setiap tenant punya database dan subdomain sendiri.
 *
 * Kolom tetap: id (slug), name, is_active, subscription_ends_at, max_employees.
 * Atribut virtual (kolom data JSON): brand_name, primary_color, logo_path, modules.
 *
 * @property string $id
 * @property string $name
 * @property bool $is_active
 * @property Carbon|null $subscription_ends_at
 * @property int|null $max_employees
 * @property string|null $brand_name
 * @property string|null $primary_color
 * @property string|null $logo_path
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    public const DEFAULT_PRIMARY_COLOR = '#1F3A5F';

    /**
     * @return list<string>
     */
    public static function getCustomColumns(): array
    {
        return ['id', 'name', 'is_active', 'subscription_ends_at', 'max_employees', 'created_at', 'updated_at'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'subscription_ends_at' => 'date',
            'max_employees' => 'integer',
        ];
    }

    /**
     * Tenant boleh dipakai bila aktif dan masa sewanya belum habis.
     */
    public function isAccessible(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return $this->subscription_ends_at === null || $this->subscription_ends_at->endOfDay()->isFuture();
    }

    /**
     * Modul opsional yang aktif. Null (perusahaan lama) berarti semua aktif; perusahaan baru dimulai tanpa modul opsional.
     */
    public function hasModule(Module $module): bool
    {
        return $this->modules === null || in_array($module->value, (array) $this->modules, true);
    }

    public function brandName(): string
    {
        return filled($this->brand_name) ? $this->brand_name : $this->name;
    }

    public function primaryColor(): string
    {
        return filled($this->primary_color) ? $this->primary_color : self::DEFAULT_PRIMARY_COLOR;
    }

    /**
     * Logo disimpan di disk public pusat (bukan disk tenant) agar bisa diakses dari subdomain mana pun.
     */
    public function logoUrl(): ?string
    {
        return filled($this->logo_path) ? Storage::disk('public')->url($this->logo_path) : null;
    }

    /**
     * Domain utama tenant dalam bentuk host lengkap, misalnya "acme.altera.id".
     */
    public function primaryHost(): ?string
    {
        $domain = $this->domains->first()?->domain;

        if ($domain === null) {
            return null;
        }

        if (str_contains($domain, '.')) {
            return $domain;
        }

        $centralDomain = config('tenancy.central_domains')[0] ?? 'localhost';

        return $domain.'.'.$centralDomain;
    }

    /**
     * URL panel admin tenant, mengikuti skema & port request saat ini (berguna saat pengembangan lokal).
     */
    public function adminUrl(): ?string
    {
        $host = $this->primaryHost();

        if ($host === null) {
            return null;
        }

        $request = request();
        $port = in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();

        return $request->getScheme().'://'.$host.$port.'/admin';
    }
}
