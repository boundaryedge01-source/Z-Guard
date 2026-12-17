<?php

namespace App\Support;

/**
 * Palet warna panel dari satu warna merek.
 *
 * Generator bawaan Filament menggeser warna gelap (mis. navy) menjadi biru terang. Di sini warna merek
 * dikunci tepat di tingkat 600 (tombol, menu aktif), lalu tingkat lain dicampur dengan putih/hitam.
 */
class BrandPalette
{
    /** Porsi putih (angka positif) atau hitam (angka negatif) per tingkat warna. */
    private const MIX = [
        50 => 0.93, 100 => 0.86, 200 => 0.72, 300 => 0.55, 400 => 0.35, 500 => 0.16,
        600 => 0.0, 700 => -0.15, 800 => -0.3, 900 => -0.45, 950 => -0.6,
    ];

    /**
     * @return array<int, string>
     */
    public static function from(string $hex): array
    {
        $value = ltrim($hex, '#');

        if (! preg_match('/^[0-9a-fA-F]{6}$/', $value)) {
            $value = '1F3A5F';
        }

        $rgb = array_map('hexdec', str_split($value, 2));
        $palette = [];

        foreach (self::MIX as $shade => $amount) {
            $target = $amount >= 0 ? 255 : 0;
            $weight = abs($amount);
            $mixed = array_map(fn (int $channel): int => (int) round($channel + ($target - $channel) * $weight), $rgb);
            $palette[$shade] = sprintf('#%02x%02x%02x', ...$mixed);
        }

        return $palette;
    }
}
