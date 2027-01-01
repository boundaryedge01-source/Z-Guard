<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Approvals\ApprovalService;
use App\Domain\Attendance\OpenAttendance;
use App\Domain\Reports\PostReportService;
use App\Enums\AttendanceStatus;
use App\Enums\Module;
use App\Enums\PostReportKind;
use App\Enums\PostReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AttendanceResource;
use App\Models\ApprovalStep;
use App\Models\Attendance;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __construct(private ApprovalService $approvals, private PostReportService $reports) {}

    /**
     * Data beranda: greeting, absensi aktif, rekap bulan, dan 7 hari terakhir.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;
        $now = CarbonImmutable::now();
        $month = (int) $request->integer('month', $now->month);
        $year = (int) $request->integer('year', $now->year);

        $current = OpenAttendance::for($employee, $now)
            ?? Attendance::query()->with(['shift', 'area'])
                ->where('employee_id', $employee->id)
                ->whereDate('work_date', $now->toDateString())
                ->first();

        $monthStatuses = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereYear('work_date', $year)
            ->whereMonth('work_date', $month)
            ->pluck('status');

        $count = fn (AttendanceStatus ...$statuses): int => $monthStatuses
            ->filter(fn (AttendanceStatus $status): bool => in_array($status, $statuses, true))
            ->count();

        $lastWeek = Attendance::query()
            ->with('shift')
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $now->subDays(6)->toDateString())
            ->orderByDesc('work_date')
            ->get();

        return response()->json([
            'greeting' => $this->greeting($now),
            'call_name' => $employee->call_name,
            'server_time' => $now->toIso8601String(),
            'current_attendance' => $current ? new AttendanceResource($current->loadMissing(['shift', 'area'])) : null,
            'can_check_in' => $current === null,
            'can_check_out' => $current !== null && $current->check_out_at === null,
            'summary' => [
                'month' => $month,
                'year' => $year,
                'hadir' => $count(AttendanceStatus::Hadir, AttendanceStatus::Terlambat),
                'izin' => $count(AttendanceStatus::Izin, AttendanceStatus::Cuti),
                'sakit' => $count(AttendanceStatus::Sakit),
                'terlambat' => $count(AttendanceStatus::Terlambat),
            ],
            'last_week' => AttendanceResource::collection($lastWeek),
            'pending_approvals' => $this->approvals->pendingFor($request->user(), employeeRequestsOnly: true)->count(),
            'is_approver' => $this->isApprover($request),
            'unread_notifications' => $request->user()->unreadNotifications()->count(),
            'modules' => Module::enabledValues(),
            // Atasan/Danru: menu patroli tim. Temuan yang belum ditutup: badge menu Laporan.
            'has_team' => $employee->subordinates()->exists(),
            'open_findings' => $this->reports->visibleQuery($request->user())
                ->where('kind', PostReportKind::Finding->value)
                ->where('status', '!=', PostReportStatus::Closed->value)
                ->count(),
        ]);
    }

    /**
     * Menu Approval tampil untuk atasan (punya anak buah), admin, atau yang pernah/sedang jadi approver.
     */
    private function isApprover(Request $request): bool
    {
        $user = $request->user();

        return $user->employee->subordinates()->exists()
            || $user->hasAnyRole([User::ROLE_SUPERADMIN, User::ROLE_ADMIN_HR])
            || $this->approvals->pendingFor($user, employeeRequestsOnly: true)->exists()
            || ApprovalStep::query()->where('acted_by', $user->id)->exists();
    }

    private function greeting(CarbonImmutable $now): string
    {
        return match (true) {
            $now->hour >= 4 && $now->hour < 11 => 'Selamat Pagi',
            $now->hour >= 11 && $now->hour < 15 => 'Selamat Siang',
            $now->hour >= 15 && $now->hour < 18 => 'Selamat Sore',
            default => 'Selamat Malam',
        };
    }
}
