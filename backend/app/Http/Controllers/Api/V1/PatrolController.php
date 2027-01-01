<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Attendance\AttendancePhotoService;
use App\Domain\Attendance\OpenAttendance;
use App\Domain\Patrol\PatrolAccess;
use App\Domain\Patrol\PatrolPlanner;
use App\Domain\Patrol\PatrolScanAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PatrolScanRequest;
use App\Http\Resources\PatrolRoundResource;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\PatrolRound;
use App\Models\PatrolScan;
use App\Support\Crypto\EncryptedFiles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PatrolController extends Controller
{
    private const ROUND_RELATIONS = ['area.checkpoints', 'shift', 'scans'];

    public function __construct(private readonly PatrolPlanner $planner) {}

    /**
     * Jadwal ronde shift yang sedang berjalan (atau absensi hari ini) beserta titik yang sudah/belum dipindai.
     */
    public function today(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;
        $now = CarbonImmutable::now();

        $attendance = OpenAttendance::for($employee, $now)
            ?? Attendance::query()->where('employee_id', $employee->id)
                ->whereDate('work_date', $now->toDateString())
                ->latest('check_in_at')
                ->first();

        if ($attendance === null) {
            return response()->json([
                'server_time' => $now->toIso8601String(),
                'is_checked_in' => false,
                'message' => 'Absen masuk dulu untuk melihat jadwal patroli.',
                'rounds' => [],
                'current_round_id' => null,
            ]);
        }

        $this->planner->planFor($attendance);
        $this->planner->closeExpired($now);

        $rounds = PatrolRound::query()->with(self::ROUND_RELATIONS)
            ->where('attendance_id', $attendance->id)
            ->orderBy('round_no')
            ->get();

        $current = $rounds->first(fn (PatrolRound $round): bool => $round->isOpenAt($now));

        return response()->json([
            'server_time' => $now->toIso8601String(),
            'is_checked_in' => $attendance->check_out_at === null,
            'message' => $rounds->isEmpty() ? 'Shift ini tidak punya jadwal patroli.' : null,
            'area' => $attendance->area?->name,
            'rounds' => PatrolRoundResource::collection($rounds),
            'current_round_id' => $current?->id,
        ]);
    }

    /**
     * Periksa QR yang baru terbaca, sebelum petugas memotret: nama titik dan ronde berjalan.
     */
    public function check(Request $request, PatrolScanAction $action): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:255']], ['code.required' => 'QR tidak terbaca.']);

        [$round, $checkpoint] = $action->resolve($request->user()->employee, (string) $request->input('code'), CarbonImmutable::now());

        return response()->json([
            'checkpoint' => ['id' => $checkpoint->id, 'name' => $checkpoint->name, 'area' => $checkpoint->area?->name],
            'round' => [
                'id' => $round->id,
                'round_no' => $round->round_no,
                'rounds_total' => $round->rounds_total,
                'scans_count' => $round->scans_count,
                'checkpoints_total' => $round->checkpoints_total,
                'window_end' => $round->window_end->toIso8601String(),
            ],
        ]);
    }

    public function scan(PatrolScanRequest $request, PatrolScanAction $action): JsonResponse
    {
        $scan = $action->execute(
            $request->user()->employee,
            (string) $request->input('code'),
            (float) $request->input('latitude'),
            (float) $request->input('longitude'),
            $request->boolean('is_mock_location'),
            $request->file('photo'),
            $request->input('note'),
            $request->boolean('is_anomaly'),
            $request->input('device_info'),
        );

        $round = $scan->round->load(self::ROUND_RELATIONS);

        return response()->json([
            'message' => $scan->is_anomaly
                ? "Titik {$scan->checkpoint->name} tercatat. Kejanggalan dikirim ke atasan."
                : "Titik {$scan->checkpoint->name} tercatat ({$round->scans_count}/{$round->checkpoints_total}).",
            'data' => new PatrolRoundResource($round),
        ], 201);
    }

    public function round(Request $request, int $id): PatrolRoundResource
    {
        $round = PatrolRound::query()->with([...self::ROUND_RELATIONS, 'employee'])->findOrFail($id);
        abort_unless(PatrolAccess::canView($request->user(), $round->employee), 404);

        return new PatrolRoundResource($round);
    }

    /**
     * Ringkasan patroli anak buah hari ini, untuk atasan/Danru.
     */
    public function team(Request $request): JsonResponse
    {
        $user = $request->user();
        $now = CarbonImmutable::now();
        $this->planner->closeExpired($now);

        $rounds = PatrolRound::query()->with([...self::ROUND_RELATIONS, 'employee'])
            ->whereHas('employee', fn (Builder $query) => $query->where('supervisor_id', $user->employee_id))
            ->where('window_start', '<=', $now->addHours(12))
            ->where('window_end', '>=', $now->subHours(24))
            ->orderBy('window_start')
            ->get();

        $members = Employee::query()->where('supervisor_id', $user->employee_id)->where('is_active', true)->count();

        return response()->json([
            'server_time' => $now->toIso8601String(),
            'team_size' => $members,
            'rounds' => PatrolRoundResource::collection($rounds),
        ]);
    }

    public function photo(Request $request, EncryptedFiles $files, int $id): Response
    {
        $scan = PatrolScan::query()->with('employee')->findOrFail($id);
        abort_unless($scan->photo_path && PatrolAccess::canView($request->user(), $scan->employee), 404);

        return $files->response($scan->photo_path, disk: AttendancePhotoService::DISK);
    }
}
