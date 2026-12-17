<?php

use App\Support\BrandPalette;

it('mengunci warna merek tepat di tingkat 600', function (): void {
    $palette = BrandPalette::from('#1F3A5F');

    expect($palette[600])->toBe('#1f3a5f')
        ->and(array_keys($palette))->toBe([50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950]);
});

it('makin terang di tingkat rendah dan makin gelap di tingkat tinggi', function (): void {
    $palette = BrandPalette::from('#1F3A5F');
    $lightness = fn (string $hex): int => array_sum(array_map('hexdec', str_split(ltrim($hex, '#'), 2)));

    expect($lightness($palette[50]))->toBeGreaterThan($lightness($palette[300]))
        ->and($lightness($palette[300]))->toBeGreaterThan($lightness($palette[600]))
        ->and($lightness($palette[600]))->toBeGreaterThan($lightness($palette[950]));
});

it('memakai navy bawaan bila warna tidak valid', function (): void {
    expect(BrandPalette::from('merah')[600])->toBe('#1f3a5f');
});
