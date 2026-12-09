<?php

use App\Domain\Attendance\GeoService;

it('returns zero for the same point', function () {
    expect(GeoService::distanceMeters(-6.2915, 106.8075, -6.2915, 106.8075))->toBe(0.0);
});

it('measures about 111 km per degree of latitude', function () {
    $distance = GeoService::distanceMeters(0, 0, 1, 0);

    expect($distance)->toBeGreaterThan(111000)->toBeLessThan(111400);
});

it('measures short distances within a meter', function () {
    // 0.0009 derajat lintang ~ 100 m.
    $distance = GeoService::distanceMeters(-6.2915, 106.8075, -6.2906, 106.8075);

    expect($distance)->toBeGreaterThan(99)->toBeLessThan(101);
});
