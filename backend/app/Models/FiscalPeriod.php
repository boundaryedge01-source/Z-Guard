<?php

namespace App\Models;

use App\Enums\FiscalPeriodStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Periode buku satu bulan kalender.
 */
#[Fillable(['year', 'month', 'status', 'closed_at', 'closed_by'])]
class FiscalPeriod extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'open',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'status' => FiscalPeriodStatus::class,
            'closed_at' => 'datetime',
        ];
    }

    /**
     * Periode untuk tanggal tertentu; dibuat otomatis (terbuka) bila belum ada.
     */
    public static function forDate(CarbonInterface $date): self
    {
        return static::query()->firstOrCreate(['year' => $date->year, 'month' => $date->month]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<Journal, $this>
     */
    public function journals(): HasMany
    {
        return $this->hasMany(Journal::class);
    }

    public function isOpen(): bool
    {
        return $this->status === FiscalPeriodStatus::Open;
    }

    public function code(): string
    {
        return sprintf('%04d-%02d', $this->year, $this->month);
    }

    public function startDate(): CarbonImmutable
    {
        return CarbonImmutable::create($this->year, $this->month, 1);
    }

    public function endDate(): CarbonImmutable
    {
        return $this->startDate()->endOfMonth()->startOfDay();
    }

    public function label(): string
    {
        return $this->startDate()->locale('id')->translatedFormat('F Y');
    }
}
