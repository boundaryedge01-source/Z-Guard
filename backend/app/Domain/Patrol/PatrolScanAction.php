<?php

namespace App\Domain\Patrol;

use App\Domain\Attendance\AttendancePhotoService;
use App\Domain\Attendance\GeoService;
use App\Domain\Attendance\OpenAttendance;
use App\Domain\Reports\PostReportService;
use App\Models\Employee;
use App\Models\PatrolCheckpoint;
use App\Models\PatrolRound;
use App\Models\PatrolScan;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Catat pindaian satu titik patroli. Waktu memakai jam server; QR, area, jadwal ronde, dan pindaian ganda
 * diperiksa di server.
 */
class PatrolScanAction
{
    public function __construct(
        private readonly PatrolPlanner $planner,
        private readonly AttendancePhotoService $photos,
        private readonly PostReportService $reports,
    ) {}

    /**
     * Periksa QR tanpa menyimpan apa pun: titik mana dan ronde yang sedang berjalan.
     * Dipakai aplikasi sesudah QR terbaca (sebelum foto) dan oleh {@see execute()}.
     *
     * @return array{0: PatrolRound, 1: PatrolCheckpoint}
     *
     * @throws PatrolException
     */
    public function resolve(Employee $employee, string $qrPayload, CarbonImmutable $now): array
    {
        $attendance = OpenAttendance::for($employee, $now);
        if ($attendance === null) {
            throw new PatrolException('not_checked_in', 'Absen masuk dulu sebelum patroli.');
        }

        $code = PatrolCheckpoint::codeFromPayload($qrPayload);
        $checkpoint = PatrolCheckpoint::query()->with('area')->where('code', $code)->first();
        if ($checkpoint === null || ! $checkpoint->is_active) {
            throw new PatrolException('unknown_qr', 'QR ini bukan titik patroli yang aktif. Minta admin mencetak ulang QR titik ini.');
        }

        if ($checkpoint->area_id !== $attendance->area_id) {
            throw new PatrolException('wrong_area', "QR ini milik area {$checkpoint->area->name}, bukan area tugas Anda hari ini.");
        }

        $rounds = $this->planner->planFor($attendance);
        if ($rounds->isEmpty()) {
            throw new PatrolException('no_schedule', 'Shift Anda tidak punya jadwal patroli. Hubungi admin bila ini keliru.');
        }

        /** @var PatrolRound|null $round */
        $round = $rounds->first(fn (PatrolRound $round): bool => $round->isOpenAt($now));
        if ($round === null) {
            /** @var PatrolRound|null $next */
            $next = $rounds->first(fn (PatrolRound $round): bool => $round->window_start->greaterThan($now));

            throw new PatrolException('outside_round', $next
                ? sprintf('Belum waktunya patroli. Ronde %d dimulai pukul %s.', $next->round_no, $next->window_start->format('H:i'))
                : 'Semua ronde patroli shift ini sudah lewat.', $next ? ['next_round_at' => $next->window_start->toIso8601String()] : []);
        }

        if (PatrolScan::query()->where('patrol_round_id', $round->id)->where('patrol_checkpoint_id', $checkpoint->id)->exists()) {
            throw new PatrolException('already_scanned', "Titik {$checkpoint->name} sudah dipindai di ronde {$round->round_no}.");
        }

        return [$round, $checkpoint];
    }

    /**
     * @throws PatrolException
     */
    public function execute(
        Employee $employee,
        string $qrPayload,
        float $lat,
        float $lng,
        bool $isMockLocation,
        UploadedFile $photo,
        ?string $note,
        bool $isAnomaly,
        ?string $deviceInfo = null,
    ): PatrolScan {
        $now = CarbonImmutable::now();

        if ($isMockLocation) {
            throw new PatrolException('mock_location', 'Terdeteksi lokasi palsu (fake GPS). Matikan aplikasi pengubah lokasi.');
        }

        [$round, $checkpoint] = $this->resolve($employee, $qrPayload, $now);

        $distance = $checkpoint->latitude !== null && $checkpoint->longitude !== null
            ? (int) round(GeoService::distanceMeters($lat, $lng, $checkpoint->latitude, $checkpoint->longitude))
            : null;

        $path = $this->photos->store($photo, $employee, $now, $lat, $lng, 'patrol');

        return DB::transaction(function () use ($round, $checkpoint, $employee, $now, $path, $lat, $lng, $distance, $note, $isAnomaly, $deviceInfo): PatrolScan {
            $scan = PatrolScan::query()->create([
                'patrol_round_id' => $round->id,
                'patrol_checkpoint_id' => $checkpoint->id,
                'employee_id' => $employee->id,
                'scanned_at' => $now,
                'photo_path' => $path,
                'latitude' => $lat,
                'longitude' => $lng,
                'distance_m' => $distance,
                'note' => filled($note) ? trim((string) $note) : null,
                'is_anomaly' => $isAnomaly,
                'device_info' => $deviceInfo,
            ]);

            $round->refreshStatus($now);

            // Kejanggalan langsung menjadi temuan untuk atasan.
            if ($isAnomaly) {
                $this->reports->createFromScan($scan);
            }

            return $scan->setRelation('round', $round)->setRelation('checkpoint', $checkpoint);
        });
    }
}
