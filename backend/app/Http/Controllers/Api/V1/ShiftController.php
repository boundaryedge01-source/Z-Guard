<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Attendance\AvailableShifts;
use App\Domain\Attendance\ShiftWindow;
use App\Http\Controllers\Controller;
use App\Http\Resources\ShiftResource;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    /**
     * Shift yang bisa dipilih hari ini, dengan shift yang sedang berlaku sebagai pilihan awal.
     */
    public function today(Request $request): JsonResponse
    {
        $shifts = AvailableShifts::for($request->user()->employee);
        $now = CarbonImmutable::now();

        $suggested = $shifts->first(fn (Shift $shift): bool => ShiftWindow::resolve($shift, $now) !== null);

        return response()->json([
            'data' => ShiftResource::collection($shifts),
            'suggested_shift_id' => $suggested?->id,
        ]);
    }
}
