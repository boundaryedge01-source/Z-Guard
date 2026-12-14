<?php

namespace App\Support\Crypto;

/**
 * Blind index HMAC-SHA256: nilai tetap bisa dicari dan dicek keunikannya tanpa disimpan terbuka.
 * Nilai dinormalisasi dulu (mis. hanya angka), lalu di-HMAC dengan kunci per perusahaan.
 */
class BlindIndex
{
    public const DIGITS = 'digits';

    public const PHONE = 'phone';

    public const TEXT = 'text';

    public function __construct(private readonly KeyRing $keys) {}

    public function compute(string $field, mixed $value, string $normalizer = self::DIGITS): ?string
    {
        $normalized = self::normalize($value, $normalizer);
        if ($normalized === null) {
            return null;
        }

        return hash_hmac('sha256', $field.'|'.$normalized, $this->keys->key(KeyRing::PURPOSE_BLIND_INDEX));
    }

    public static function normalize(mixed $value, string $normalizer): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);
        $normalized = match ($normalizer) {
            self::DIGITS => preg_replace('/\D+/', '', $value),
            self::PHONE => self::normalizePhone($value),
            default => mb_strtolower(preg_replace('/\s+/', ' ', $value) ?? ''),
        };

        return $normalized === '' || $normalized === null ? null : $normalized;
    }

    /**
     * 0812..., +62812..., 62812..., dan 812... dianggap nomor yang sama (628...).
     */
    private static function normalizePhone(string $value): string
    {
        $digits = (string) preg_replace('/\D+/', '', $value);

        return match (true) {
            str_starts_with($digits, '62') => $digits,
            str_starts_with($digits, '0') => '62'.substr($digits, 1),
            str_starts_with($digits, '8') => '62'.$digits,
            default => $digits,
        };
    }
}
