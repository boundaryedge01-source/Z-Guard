<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Titik patroli yang ditempeli QR. Isi QR adalah {@see self::QR_PREFIX} + kode acak.
 */
#[Fillable(['area_id', 'name', 'sort_order', 'code', 'latitude', 'longitude', 'is_active'])]
class PatrolCheckpoint extends Model
{
    /** Awalan isi QR, supaya aplikasi bisa menolak QR lain (mis. QR pembayaran) dengan pesan yang jelas. */
    public const QR_PREFIX = 'ALTERA-PATROLI:';

    protected static function booted(): void
    {
        static::creating(function (self $checkpoint): void {
            $checkpoint->code ??= self::newCode();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'latitude' => 'float',
            'longitude' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public static function newCode(): string
    {
        return Str::random(32);
    }

    /**
     * Teks yang ditanam di QR.
     */
    public function qrPayload(): string
    {
        return self::QR_PREFIX.$this->code;
    }

    /**
     * Ambil kode dari isi QR yang dipindai (dengan atau tanpa awalan).
     */
    public static function codeFromPayload(string $payload): string
    {
        $payload = trim($payload);

        return str_starts_with($payload, self::QR_PREFIX) ? substr($payload, strlen(self::QR_PREFIX)) : $payload;
    }

    /**
     * Ganti kode QR; QR lama langsung tidak berlaku.
     */
    public function regenerateCode(): void
    {
        $this->update(['code' => self::newCode()]);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * @return HasMany<PatrolScan, $this>
     */
    public function scans(): HasMany
    {
        return $this->hasMany(PatrolScan::class);
    }
}
