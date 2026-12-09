<?php

namespace App\Domain\Attendance;

use App\Models\Attendance;
use App\Models\AttendanceRejection;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

class CheckOutAction
{
    /**
     * Batas jam setelah shift selesai untuk masih bisa absen pulang.
     */
    private const CHECK_OUT_GRACE_HOURS = 6;

    public function __construct(private AttendancePhotoService $photos) {}

    /**
     * Catat absen pulang untuk absensi yang masih terbuka (termasuk shift malam kemarin).
     *
     * @throws AttendanceException
     */
    public function execute(
        Employee $employee,
        float $lat,
        float $lng,
        bool $isMockLocation,
        UploadedFile $photo,
        ?string $deviceInfo = null,
    ): Attendance {
        $now = CarbonImmutable::now();

        $attendance = OpenAttendance::for($employee, $now);
        if ($attendance === null) {
            throw new AttendanceException('not_checked_in', 'Anda belum absen masuk, atau shift sudah lama berakhir.');
        }

        if ($isMockLocation) {
            $this->reject($employee, 'mock_location', $lat, $lng, null, true, $deviceInfo);

            throw new AttendanceException('mock_location', 'Terdeteksi lokasi palsu (fake GPS). Matikan aplikasi pengubah lokasi.');
        }

        $area = $attendance->area ?? $employee->area;
        $distance = (int) round(GeoService::distanceMeters($lat, $lng, $area->latitude, $area->longitude));
        if ($distance > $area->radius_m) {
            $this->reject($employee, 'outside_radius', $lat, $lng, $distance, false, $deviceInfo);

            throw new AttendanceException('outside_radius', "Anda berada di luar radius area {$area->name} ({$distance} m dari titik, maksimal {$area->radius_m} m).", [
                'distance_m' => $distance,
                'radius_m' => $area->radius_m,
            ]);
        }

        $earlyLeave = $attendance->scheduled_end && $now->lessThan($attendance->scheduled_end)
            ? (int) $now->diffInMinutes($attendance->scheduled_end)
            : 0;

        $attendance->update([
            'check_out_at' => $now,
            'check_out_photo' => $this->photos->store($photo, $employee, $now, $lat, $lng, 'out'),
            'check_out_lat' => $lat,
            'check_out_lng' => $lng,
            'check_out_distance_m' => $distance,
            'early_leave_minutes' => $earlyLeave,
        ]);

        return $attendance->refresh();
    }

    public static function graceHours(): int
    {
        return self::CHECK_OUT_GRACE_HOURS;
    }

    private function reject(Employee $employee, string $reason, float $lat, float $lng, ?int $distance, bool $isMock, ?string $deviceInfo): void
    {
        AttendanceRejection::query()->create([
            'employee_id' => $employee->id,
            'type' => 'out',
            'reason' => $reason,
            'latitude' => $lat,
            'longitude' => $lng,
            'distance_m' => $distance,
            'is_mock_location' => $isMock,
            'device_info' => $deviceInfo,
            'created_at' => now(),
        ]);
    }
}
