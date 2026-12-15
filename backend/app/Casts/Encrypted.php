<?php

namespace App\Casts;

use App\Support\Crypto\DataEncrypter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Kolom terenkripsi AES-256-GCM dengan tipe nilai: string (bawaan), date, float, integer, atau array.
 * Contoh: 'birth_date' => Encrypted::class.':date'. Nominal uang memakai ':integer' (rupiah bulat).
 *
 * @implements CastsAttributes<mixed, mixed>
 */
class Encrypted implements CastsAttributes
{
    public function __construct(private readonly string $type = 'string') {}

    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }

        $plain = app(DataEncrypter::class)->decryptString($value);

        return match ($this->type) {
            'date' => Carbon::parse($plain)->startOfDay(),
            'immutable_date' => CarbonImmutable::parse($plain)->startOfDay(),
            'float' => (float) $plain,
            'integer' => (int) $plain,
            'array' => json_decode($plain, true),
            default => $plain,
        };
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $plain = match ($this->type) {
            'date', 'immutable_date' => Carbon::parse($value)->toDateString(),
            'float' => (string) (float) $value,
            'integer' => (string) (int) round((float) $value),
            'array' => json_encode($value, JSON_THROW_ON_ERROR),
            default => (string) $value,
        };

        return app(DataEncrypter::class)->encryptString($plain);
    }
}
