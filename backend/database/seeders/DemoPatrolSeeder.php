<?php

namespace Database\Seeders;

use App\Domain\Patrol\PatrolPlanner;
use App\Domain\Reports\PostReportService;
use App\Domain\Reports\SupplyRequestService;
use App\Models\Area;
use App\Models\Attendance;
use App\Models\PatrolCheckpoint;
use App\Models\PatrolRound;
use App\Models\PatrolScan;
use App\Models\PostReport;
use App\Models\Shift;
use App\Models\SupplyRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\Concerns\ApprovesDemoRequests;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Data peragaan patroli dan laporan pos: titik QR, jadwal ronde, riwayat 3 hari (ada yang terlewat dan
 * sebagian), temuan jejak sepatu dengan perintah Danru, laporan paket, dan permintaan barang.
 * Aman dijalankan ulang: tiap bagian dilewati bila datanya sudah ada.
 */
class DemoPatrolSeeder extends Seeder
{
    use ApprovesDemoRequests;

    /**
     * Titik patroli per area: [nama, geser lintang, geser bujur] dari titik pusat area (sekitar 20-40 m).
     *
     * @var array<string, list<array{0: string, 1: float, 2: float}>>
     */
    private const CHECKPOINTS = [
        'Head Office' => [
            ['Tembok Utara', 0.00030, 0.0],
            ['Tembok Timur', 0.0, 0.00030],
            ['Tembok Selatan', -0.00030, 0.0],
            ['Tembok Barat', 0.0, -0.00030],
        ],
        'BNA Office' => [
            ['Pintu Utama', 0.00015, 0.0],
            ['Ruang ATM', 0.0, 0.00020],
            ['Parkir Belakang', -0.00035, 0.0],
        ],
    ];

    /**
     * Jumlah ronde per shift di tiap area. Office Hour tidak berpatroli: shift itu dipakai staf kantor dan Danru.
     *
     * @var array<string, array<string, int>>
     */
    private const ROUNDS = [
        'Head Office' => ['CMO Pagi' => 3, 'CMO Malam' => 3],
        'BNA Office' => ['Ops. ATM' => 2],
    ];

    private const NOTES = [
        'Aman, pintu terkunci.',
        'Aman.',
        'Lampu sorot menyala, tidak ada orang.',
        'Aman, pagar tertutup.',
        null,
    ];

    private User $admin;

    public function run(): void
    {
        Notification::fake();
        $this->admin = User::role(User::ROLE_SUPERADMIN)->orderBy('id')->firstOrFail();

        $this->checkpoints();
        $this->schedule();
        $this->history(CarbonImmutable::now());
        $this->reports();
        $this->supplies();
    }

    private function checkpoints(): void
    {
        if (PatrolCheckpoint::query()->exists()) {
            return;
        }

        foreach (self::CHECKPOINTS as $areaName => $points) {
            $area = Area::query()->where('name', $areaName)->first();
            if ($area === null) {
                continue;
            }
            foreach ($points as $index => [$name, $dLat, $dLng]) {
                PatrolCheckpoint::query()->create([
                    'area_id' => $area->id,
                    'name' => $name,
                    'sort_order' => $index + 1,
                    'latitude' => $area->latitude !== null ? round((float) $area->latitude + $dLat, 7) : null,
                    'longitude' => $area->longitude !== null ? round((float) $area->longitude + $dLng, 7) : null,
                ]);
            }
        }
    }

    private function schedule(): void
    {
        $shifts = Shift::query()->pluck('id', 'name');

        foreach (self::ROUNDS as $areaName => $perShift) {
            $area = Area::query()->where('name', $areaName)->first();
            if ($area === null) {
                continue;
            }
            foreach ($perShift as $shiftName => $rounds) {
                $shiftId = $shifts[$shiftName] ?? null;
                if ($shiftId === null) {
                    continue;
                }
                // Hanya mengisi jadwal yang belum diatur admin.
                $area->shifts()->syncWithoutDetaching([$shiftId]);
                DB::table('area_shift')->where('area_id', $area->id)->where('shift_id', $shiftId)
                    ->where('patrol_rounds', 0)->update(['patrol_rounds' => $rounds]);
            }
        }
    }

    /**
     * Ronde untuk absensi 3 hari terakhir. Sebagian besar lengkap; satu ronde terlewat, satu sebagian,
     * dan satu titik ditandai ada kejanggalan (jejak sepatu).
     */
    private function history(CarbonImmutable $now): void
    {
        if (PatrolRound::query()->exists()) {
            return;
        }

        $planner = app(PatrolPlanner::class);
        // Tiga hari kerja terakhir yang punya absensi (riwayat absensi peragaan bisa berhenti sebelum hari ini).
        $dates = Attendance::query()->whereDate('work_date', '<=', $now->toDateString())
            ->orderByDesc('work_date')->distinct()->limit(3)->pluck('work_date')
            ->map(fn ($date): string => CarbonImmutable::parse($date)->toDateString());
        if ($dates->isEmpty()) {
            return;
        }
        $featured = $dates->get(1, $dates->first());

        $attendances = Attendance::query()
            ->whereIn(DB::raw('date(work_date)'), $dates->all())
            ->whereNotNull('check_in_at')
            ->with('employee')
            ->orderBy('work_date')
            ->orderBy('employee_id')
            ->get();

        mt_srand(2027);
        foreach ($attendances as $attendance) {
            $rounds = $planner->planFor($attendance);
            $checkpoints = PatrolCheckpoint::query()->active()->where('area_id', $attendance->area_id)->orderBy('sort_order')->get();
            $isYesterday = $attendance->work_date->toDateString() === $featured;
            $nip = $attendance->employee?->nip;

            foreach ($rounds as $round) {
                /** @var PatrolRound $round */
                $start = CarbonImmutable::instance($round->window_start);
                if ($start->isAfter($now)) {
                    continue;
                }

                $take = $checkpoints->count();
                if ($isYesterday && $nip === 'A0226' && $round->round_no === 3) {
                    $take = 0; // terlewat
                } elseif ($isYesterday && $nip === 'A0226' && $round->round_no === 1) {
                    $take = 2; // sebagian
                }

                $at = $start->addMinutes(mt_rand(5, 25));
                foreach ($checkpoints->take($take) as $checkpoint) {
                    if ($at->isAfter($now)) {
                        break;
                    }
                    $anomaly = $isYesterday && $nip === 'A0225' && $round->round_no === 2 && $checkpoint->name === 'Tembok Timur';
                    $scan = PatrolScan::query()->create([
                        'patrol_round_id' => $round->id,
                        'patrol_checkpoint_id' => $checkpoint->id,
                        'employee_id' => $attendance->employee_id,
                        'scanned_at' => $at,
                        'latitude' => $checkpoint->latitude,
                        'longitude' => $checkpoint->longitude,
                        'distance_m' => $checkpoint->latitude !== null ? mt_rand(2, 9) : null,
                        'note' => $anomaly
                            ? 'Ada jejak kaki sepatu di sisi tembok timur, mengarah ke parkiran belakang. Tanah masih basah.'
                            : self::NOTES[mt_rand(0, count(self::NOTES) - 1)],
                        'is_anomaly' => $anomaly,
                        'device_info' => 'Data peragaan',
                    ]);
                    if ($anomaly) {
                        $this->finding($scan);
                    }
                    $at = $at->addMinutes(mt_rand(4, 9));
                }
                $round->refreshStatus($now);
            }
        }

        $planner->closeExpired($now);
    }

    private function finding(PatrolScan $scan): void
    {
        $reports = app(PostReportService::class);
        $report = $reports->createFromScan($scan);
        $report->forceFill(['created_at' => $scan->scanned_at, 'updated_at' => $scan->scanned_at])->save();

        $danru = User::query()->where('nip', 'A0100')->first();
        $guard = User::query()->where('employee_id', $scan->employee_id)->first();
        if ($danru === null || $guard === null) {
            return;
        }

        $command = $reports->reply($report, $danru, 'Periksa area belakang sampai parkiran. Cek pintu gudang, foto hasilnya.', null);
        $command->forceFill(['created_at' => $scan->scanned_at->addMinutes(12)])->save();

        $followUp = $reports->reply($report, $guard, 'Sudah dicek bersama Rahmat. Pintu gudang terkunci, jejak berhenti di parkiran. Kemungkinan petugas kebersihan yang lewat pagi. Tidak ada barang hilang.', null);
        $followUp->forceFill(['created_at' => $scan->scanned_at->addMinutes(41)])->save();
    }

    private function reports(): void
    {
        if (PostReport::query()->where('kind', 'info')->exists()) {
            return;
        }
        $rahmat = User::query()->where('nip', 'A0226')->first();
        if ($rahmat === null) {
            return;
        }

        $report = app(PostReportService::class)->create($rahmat, [
            'kind' => 'info',
            'audience' => 'all_post',
            'title' => 'Paket atas nama Pak Hendra di pos depan',
            'body' => 'Paket dari kurir JNE (1 kardus sedang) sudah diterima dan ditandatangani. Disimpan di lemari pos depan, mohon diinfokan bila Pak Hendra lewat.',
        ], null);
        $report->forceFill(['created_at' => now()->subHours(3), 'updated_at' => now()->subHours(3)])->save();
    }

    private function supplies(): void
    {
        if (SupplyRequest::query()->exists()) {
            return;
        }
        $service = app(SupplyRequestService::class);

        $udin = User::query()->where('nip', 'A0225')->first();
        if ($udin?->employee !== null) {
            $service->create($udin->employee, [
                'item_name' => 'Baterai senter AA', 'quantity' => 4, 'unit' => 'buah',
                'reason' => 'Senter pos depan mulai redup saat patroli malam.',
            ], null, $udin);
        }

        $rahmat = User::query()->where('nip', 'A0226')->first();
        if ($rahmat?->employee !== null) {
            $torch = $service->create($rahmat->employee, [
                'item_name' => 'Lampu senter LED', 'quantity' => 1, 'unit' => 'buah',
                'reason' => 'Senter lama jatuh dan pecah saat patroli tembok barat.',
            ], null, $rahmat);
            $this->approveAll($torch, $this->admin);
            $service->markShipped($torch->refresh(), $this->admin, 'Dibawa kurir kantor bersama logistik mingguan.');
        }
    }
}
