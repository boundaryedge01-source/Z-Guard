<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Attendance\AttendancePhotoService;
use App\Domain\Attendance\CheckInAction;
use App\Domain\Attendance\CheckOutAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AttendanceRequest;
use App\Http\Resources\AttendanceResource;
use App\Models\Attendance;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    /**
     * Riwayat absensi pegawai dalam rentang tanggal (default 30 hari terakhir).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $to = $request->date('to') ?? CarbonImmutable::today();
        $from = $request->date('from') ?? $to->copy()->subDays(29);

        $attendances = Attendance::query()
            ->with(['shift', 'area'])
            ->where('employee_id', $request->user()->employee_id)
            ->whereDate('work_date', '>=', $from->toDateString())
            ->whereDate('work_date', '<=', $to->toDateString())
            ->orderByDesc('work_date')
            ->get();

        return AttendanceResource::collection($attendances);
    }

    public function checkIn(AttendanceRequest $request, CheckInAction $action): JsonResponse
    {
        $attendance = $action->execute(
            $request->user()->employee,
            Shift::query()->findOrFail($request->integer('shift_id')),
            (float) $request->input('latitude'),
            (float) $request->input('longitude'),
            $request->boolean('is_mock_location'),
            $request->file('photo'),
            $request->input('device_info'),
        );

        return response()->json([
            'message' => 'Absen masuk berhasil.',
            'data' => new AttendanceResource($attendance->load(['shift', 'area'])),
        ], 201);
    }

    public function checkOut(AttendanceRequest $request, CheckOutAction $action): JsonResponse
    {
        $attendance = $action->execute(
            $request->user()->employee,
            (float) $request->input('latitude'),
            (float) $request->input('longitude'),
            $request->boolean('is_mock_location'),
            $request->file('photo'),
            $request->input('device_info'),
        );

        return response()->json([
            'message' => 'Absen pulang berhasil.',
            'data' => new AttendanceResource($attendance->load(['shift', 'area'])),
        ]);
    }

    /**
     * Foto selfie absen; hanya pemilik absensi yang boleh melihat lewat API.
     */
    public function photo(Request $request, Attendance $attendance, string $type): StreamedResponse
    {
        abort_unless($attendance->employee_id === $request->user()->employee_id, 403);

        $path = $type === 'in' ? $attendance->check_in_photo : $attendance->check_out_photo;
        abort_if($path === null || ! Storage::disk(AttendancePhotoService::DISK)->exists($path), 404);

        return Storage::disk(AttendancePhotoService::DISK)->response($path);
    }
}
