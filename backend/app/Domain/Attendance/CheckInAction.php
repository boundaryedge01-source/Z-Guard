<?php

namespace App\Domain\Attendance;

use App\Domain\Leave\ApplyApprovedLeave;
use App\Domain\Patrol\PatrolPlanner;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\AttendanceRejection;
use App\Models\Employee;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

class CheckInAction
{
    public function __construct(
        private AttendancePhotoService $photos,
        private PatrolPlanner $patrols,
    ) {}

    /**
     * Catat absen masuk. Waktu memakai jam server; lokasi dan radius divalidasi ulang di server.
     *
     * @throws AttendanceException
     */
    public function execute(
        Employee $employee,
        Shift $shift,
        float $lat,
        float $lng,
        bool $isMockLocation,
        UploadedFile $photo,
        ?string $deviceInfo = null,
    ): Attendance {
        $now = CarbonImmutable::now();
        $area = $employee->area;

        if (! $employee->is_active) {
            throw new AttendanceException('inactive', 'Akun pegawai tidak aktif.');
        }

        if ($area === null) {
            throw new AttendanceException('no_area', 'Anda belum ditempatkan di area mana pun. Hubungi admin.');
        }

        if ($isMockLocation) {
            $this->reject($employee, 'mock_location', $lat, $lng, null, true, $deviceInfo);

            throw new AttendanceException('mock_location', 'Terdeteksi lokasi palsu (fake GPS). Matikan aplikasi pengubah lokasi.');
        }

        $distance = (int) round(GeoService::distanceMeters($lat, $lng, $area->latitude, $area->longitude));
        if ($distance > $area->radius_m) {
            $this->reject($employee, 'outside_radius', $lat, $lng, $distance, false, $deviceInfo);

            throw new AttendanceException('outside_radius', "Anda berada di luar radius area {$area->name} ({$distance} m dari titik, maksimal {$area->radius_m} m).", [
                'distance_m' => $distance,
                'radius_m' => $area->radius_m,
            ]);
        }

        if (! AvailableShifts::for($employee)->contains('id', $shift->id)) {
            throw new AttendanceException('shift_not_allowed', 'Shift ini tidak berlaku di area Anda.');
        }

        $window = ShiftWindow::resolve($shift, $now);
        if ($window === null) {
            throw new AttendanceException('outside_shift_window', "Belum waktunya atau sudah lewat jam shift {$shift->label}.");
        }

        $leave = ApplyApprovedLeave::approvedOn($employee->id, $window->workDate->toDateString());
        if ($leave !== null) {
            throw new AttendanceException('on_leave', sprintf(
                'Anda tercatat %s pada tanggal ini (pengajuan disetujui). Batalkan lewat HRD bila ternyata masuk kerja.',
                mb_strtolower($leave->leaveType->name),
            ));
        }

        $existing = Attendance::query()
            ->with('shift')
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $window->workDate->toDateString())
            ->first();
        if ($existing !== null) {
            throw new AttendanceException('already_checked_in', sprintf(
                'Anda sudah absen masuk untuk tanggal kerja %s%s. Satu tanggal kerja hanya bisa satu kali absen.',
                $window->workDate->locale('id')->translatedFormat('d F Y'),
                $existing->shift ? " (shift {$existing->shift->name})" : '',
            ));
        }

        $lateMinutes = $now->greaterThan($window->start) ? (int) $window->start->diffInMinutes($now) : 0;
        $status = $lateMinutes > $shift->late_tolerance_minutes ? AttendanceStatus::Terlambat : AttendanceStatus::Hadir;

        $attendance = Attendance::query()->create([
            'employee_id' => $employee->id,
            'work_date' => $window->workDate->toDateString(),
            'shift_id' => $shift->id,
            'area_id' => $area->id,
            'scheduled_start' => $window->start,
            'scheduled_end' => $window->end,
            'check_in_at' => $now,
            'check_in_photo' => $this->photos->store($photo, $employee, $now, $lat, $lng, 'in'),
            'check_in_lat' => $lat,
            'check_in_lng' => $lng,
            'check_in_distance_m' => $distance,
            'status' => $status,
            'late_minutes' => $lateMinutes,
            'device_info' => $deviceInfo,
        ]);

        // Jadwal ronde patroli shift ini (aplikasi memasang pengingat dari jadwal ini).
        $this->patrols->planFor($attendance);

        return $attendance;
    }

    private function reject(Employee $employee, string $reason, float $lat, float $lng, ?int $distance, bool $isMock, ?string $deviceInfo): void
    {
        AttendanceRejection::query()->create([
            'employee_id' => $employee->id,
            'type' => 'in',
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
