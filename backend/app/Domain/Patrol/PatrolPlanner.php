<?php

namespace App\Domain\Patrol;

use App\Enums\PatrolRoundStatus;
use App\Models\Attendance;
use App\Models\PatrolCheckpoint;
use App\Models\PatrolRound;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menjadwalkan ronde patroli untuk satu absensi: lama shift dibagi rata sebanyak jumlah ronde yang diatur
 * untuk shift itu di area tugas (mis. 12 jam / 3 ronde = tiap 4 jam).
 */
class PatrolPlanner
{
    public const MAX_ROUNDS = 12;

    /**
     * Jendela waktu tiap ronde.
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public static function windows(CarbonImmutable $start, CarbonImmutable $end, int $rounds): array
    {
        $rounds = max(0, min($rounds, self::MAX_ROUNDS));
        $seconds = $end->getTimestamp() - $start->getTimestamp();
        if ($rounds === 0 || $seconds <= 0) {
            return [];
        }

        $length = intdiv($seconds, $rounds);
        $windows = [];
        for ($i = 0; $i < $rounds; $i++) {
            $windowStart = $start->addSeconds($i * $length);
            $windowEnd = $i === $rounds - 1 ? $end : $windowStart->addSeconds($length);
            $windows[] = [$windowStart, $windowEnd];
        }

        return $windows;
    }

    /**
     * Jumlah ronde yang diatur untuk shift di area (0 = tanpa patroli).
     */
    public static function roundsFor(int $areaId, ?int $shiftId): int
    {
        if ($shiftId === null) {
            return 0;
        }

        return (int) DB::table('area_shift')
            ->where('area_id', $areaId)
            ->where('shift_id', $shiftId)
            ->value('patrol_rounds');
    }

    /**
     * Ronde untuk absensi ini; dibuat bila belum ada. Jumlah titik diperbarui selama ronde belum dipindai,
     * supaya titik yang baru ditambahkan admin ikut terhitung.
     *
     * @return Collection<int, PatrolRound>
     */
    public function planFor(Attendance $attendance): Collection
    {
        $checkpoints = PatrolCheckpoint::query()->active()->where('area_id', $attendance->area_id)->count();

        $existing = PatrolRound::query()->where('attendance_id', $attendance->id)->orderBy('round_no')->get();
        if ($existing->isNotEmpty()) {
            foreach ($existing as $round) {
                if ($round->scans_count === 0 && $round->checkpoints_total !== $checkpoints) {
                    $round->update(['checkpoints_total' => $checkpoints]);
                }
            }

            return $existing;
        }

        $rounds = self::roundsFor($attendance->area_id, $attendance->shift_id);
        if ($rounds === 0 || $checkpoints === 0 || $attendance->scheduled_start === null || $attendance->scheduled_end === null) {
            return new Collection;
        }

        $windows = self::windows(
            CarbonImmutable::instance($attendance->scheduled_start),
            CarbonImmutable::instance($attendance->scheduled_end),
            $rounds,
        );

        $created = new Collection;
        foreach ($windows as $index => [$start, $end]) {
            $round = new PatrolRound([
                'attendance_id' => $attendance->id,
                'employee_id' => $attendance->employee_id,
                'area_id' => $attendance->area_id,
                'shift_id' => $attendance->shift_id,
                'work_date' => $attendance->work_date,
                'round_no' => $index + 1,
                'rounds_total' => count($windows),
                'window_start' => $start,
                'window_end' => $end,
                'checkpoints_total' => $checkpoints,
                'scans_count' => 0,
                'status' => PatrolRoundStatus::Waiting,
            ]);
            $round->status = $round->statusAt();
            $round->save();
            $created->push($round);
        }

        return $created;
    }

    /**
     * Tutup ronde yang jendelanya sudah lewat: sebagian (ada pindaian) atau terlewat. Dipanggil cron harian,
     * dan sebelum daftar patroli ditampilkan.
     */
    public function closeExpired(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $closed = 0;

        PatrolRound::query()
            ->whereIn('status', [PatrolRoundStatus::Waiting->value, PatrolRoundStatus::Running->value])
            ->where('window_start', '<=', $now)
            ->orderBy('id')
            ->chunkById(200, function (Collection $rounds) use ($now, &$closed): void {
                foreach ($rounds as $round) {
                    /** @var PatrolRound $round */
                    $status = $round->statusAt($now);
                    if ($status !== $round->status) {
                        $round->update(['status' => $status]);
                        $closed++;
                    }
                }
            });

        return $closed;
    }
}
